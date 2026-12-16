<?php

namespace Tests\Feature;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AiProviderStatus;
use App\Models\ExternalMarketQuote;
use App\Models\MarketAsset;
use App\Models\MarketNews;
use App\Models\User;
use Database\Seeders\AiProviderSeeder;
use Database\Seeders\MarketCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Phase4AiAssistantTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        (new MarketCatalogueSeeder())->run();
        (new AiProviderSeeder())->run();
    }

    public function test_unconfigured_provider_returns_honest_unavailable_without_fake_response(): void
    {
        Config::set('services.gemini.key', null);

        $viewer = User::factory()->create(['role' => 'viewer', 'is_active' => true, 'email_verified_at' => now()]);
        $conv = AiConversation::create(['user_id' => $viewer->id, 'title' => 'Test Chat', 'provider_key' => 'gemini']);

        $this->actingAs($viewer)
            ->get(route('ai.index'))
            ->assertOk()
            ->assertSee('AI Language Model Unavailable')
            ->assertSee('AI availability is controlled by deployment configuration');

        $this->actingAs($viewer)
            ->postJson(route('ai.messages.store', $conv), ['message' => 'What is Bitcoin price?'])
            ->assertStatus(503)
            ->assertJsonPath('ok', false);

        $this->assertDatabaseMissing('ai_messages', [
            'ai_conversation_id' => $conv->id,
            'role' => 'assistant',
        ]);
    }

    public function test_hosted_ai_requires_age_and_external_processing_consent_and_rejects_sensitive_prompts(): void
    {
        Config::set('hosted_demo.enabled', true);
        Config::set('ai.enabled', true);
        $viewer = User::factory()->create(['role' => 'viewer', 'is_active' => true, 'email_verified_at' => now()]);
        $conversation = AiConversation::create(['user_id' => $viewer->id, 'title' => 'Hosted Research', 'provider_key' => 'gemini']);

        $this->actingAs($viewer)
            ->postJson(route('ai.messages.store', $conversation), ['message' => 'Summarize public market indicators.'])
            ->assertForbidden();

        $this->actingAs($viewer)
            ->post(route('ai.consent.store'), ['accept_external_processing' => '1', 'confirm_age_18' => '1'])
            ->assertRedirect();

        $this->actingAs($viewer)
            ->postJson(route('ai.messages.store', $conversation), ['message' => 'My email is person@example.test'])
            ->assertStatus(422)
            ->assertJsonPath('ok', false);

        $this->assertSame(0, AiMessage::query()->where('user_id', $viewer->id)->count());
    }

    public function test_gemini_tool_calling_grounds_quotes_news_and_prevents_missing_substitution(): void
    {
        Config::set('services.gemini.key', 'test-gemini-key');
        Config::set('ai.default_provider', 'gemini');

        $btc = MarketAsset::where('symbol', 'BTC-USD')->firstOrFail();
        ExternalMarketQuote::create([
            'market_asset_id' => $btc->id,
            'provider_key' => 'coingecko',
            'price' => 46800.25,
            'percentage_change' => -2.5,
            'currency' => 'USD',
            'source_name' => 'Data provided by CoinGecko',
            'freshness_status' => 'real_time',
            'provider_timestamp' => now(),
            'retrieved_at' => now(),
            'is_latest' => true,
        ]);

        MarketNews::create([
            'url_hash' => hash('sha256', 'https://www.livemint.com/markets/test-news'),
            'title' => 'Crypto Markets Consolidate',
            'summary' => 'Bitcoin held steady near $46,800 today.',
            'publisher' => 'LiveMint',
            'category' => 'cryptocurrency',
            'url' => 'https://www.livemint.com/markets/test-news',
            'published_at' => now(),
            'retrieved_at' => now(),
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'functionCall' => [
                                    'name' => 'get_market_quotes',
                                    'args' => ['symbols' => ['BTC-USD', 'NIFTY50']],
                                ],
                            ], [
                                'functionCall' => [
                                    'name' => 'search_market_news',
                                    'args' => ['category' => 'cryptocurrency', 'limit' => 2],
                                ],
                            ]],
                        ],
                        'finishReason' => 'STOP',
                    ]],
                    'usageMetadata' => ['promptTokenCount' => 120, 'candidatesTokenCount' => 30],
                ], 200)
                ->push([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'text' => "Bitcoin (**BTC-USD**) is at **USD 46,800.25** (Real-time via Data provided by CoinGecko). **NIFTY50** is currently **Unavailable** (missing API key).\n\nSource News: LiveMint.",
                            ]],
                        ],
                        'finishReason' => 'STOP',
                    ]],
                    'usageMetadata' => ['promptTokenCount' => 240, 'candidatesTokenCount' => 65],
                ], 200),
        ]);

        $viewer = User::factory()->create(['role' => 'viewer', 'is_active' => true, 'email_verified_at' => now()]);
        $conv = AiConversation::create(['user_id' => $viewer->id, 'title' => 'New Market Research Chat', 'provider_key' => 'gemini']);

        $res = $this->actingAs($viewer)
            ->postJson(route('ai.messages.store', $conv), [
                'message' => 'What is BTC-USD and NIFTY50 price plus crypto news?',
            ]);

        $res->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('assistant_message.structured_payload.quote_cards.0.symbol', 'BTC-USD')
            ->assertJsonPath('assistant_message.structured_payload.news_references.0.publisher', 'LiveMint');

        $this->assertDatabaseHas('ai_provider_statuses', [
            'provider_key' => 'gemini',
            'request_count' => 1,
        ]);
    }

    public function test_openai_compatible_abstraction_and_error_handling_redact_secrets(): void
    {
        Config::set('ai.default_provider', 'openai');
        Config::set('services.openai.key', 'sk-secret-value-999');

        Http::fake([
            'api.openai.com/*' => Http::sequence()
                ->push([
                    'choices' => [[
                        'message' => ['role' => 'assistant', 'content' => 'Market summary in Hinglish: BTC data checked.'],
                        'finish_reason' => 'stop',
                    ]],
                    'usage' => ['prompt_tokens' => 45, 'completion_tokens' => 12],
                ], 200)
                ->push([
                    'error' => ['message' => 'Bad request sk-secret-value-999 rejected'],
                ], 500),
        ]);

        $user = User::factory()->create(['role' => 'viewer', 'is_active' => true, 'email_verified_at' => now()]);
        $conv = AiConversation::create(['user_id' => $user->id, 'title' => 'OpenAI Chat', 'provider_key' => 'openai']);

        $this->actingAs($user)
            ->postJson(route('ai.messages.store', $conv), ['message' => 'USD-INR rate batao'])
            ->assertOk()
            ->assertJsonPath('assistant_message.provider_key', 'openai');

        $failRes = $this->actingAs($user)
            ->postJson(route('ai.messages.store', $conv), ['message' => 'Trigger failure']);

        $failRes->assertStatus(502);
        $this->assertStringNotContainsString('sk-secret-value-999', (string) $failRes->json('error'));
        $status = AiProviderStatus::where('provider_key', 'openai')->firstOrFail();
        $this->assertStringNotContainsString('sk-secret-value-999', (string) $status->last_error);
    }

    public function test_conversation_ownership_rename_delete_and_rate_limiting(): void
    {
        Config::set('services.gemini.key', 'test-gemini-key');
        Config::set('ai.rate_limit_per_minute', 2);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => 'Grounded reply.']]],
                    'finishReason' => 'STOP',
                ]],
            ], 200),
        ]);

        $owner = User::factory()->create(['role' => 'viewer', 'is_active' => true, 'email_verified_at' => now()]);
        $other = User::factory()->create(['role' => 'viewer', 'is_active' => true, 'email_verified_at' => now()]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email_verified_at' => now()]);

        $conv = AiConversation::create(['user_id' => $owner->id, 'title' => 'Private Owner Chat', 'provider_key' => 'gemini']);

        // Neither another viewer nor an admin may read, rename, post in, or delete owner's private chat
        $this->actingAs($other)->get(route('ai.conversations.show', $conv))->assertForbidden();
        $this->actingAs($admin)->get(route('ai.conversations.show', $conv))->assertForbidden();
        $this->actingAs($other)->patch(route('ai.conversations.rename', $conv), ['title' => 'Hacked'])->assertForbidden();
        $this->actingAs($other)->delete(route('ai.conversations.destroy', $conv))->assertForbidden();

        // Owner rename succeeds
        $this->actingAs($owner)
            ->patch(route('ai.conversations.rename', $conv), ['title' => 'Renamed Research Chat'])
            ->assertRedirect();
        $this->assertEquals('Renamed Research Chat', $conv->fresh()->title);

        // Rate limit enforced cleanly on 3rd request within 1 minute
        $this->actingAs($owner)->postJson(route('ai.messages.store', $conv), ['message' => 'Msg 1'])->assertOk();
        $this->actingAs($owner)->postJson(route('ai.messages.store', $conv), ['message' => 'Msg 2'])->assertOk();
        $this->actingAs($owner)->postJson(route('ai.messages.store', $conv), ['message' => 'Msg 3'])->assertStatus(429);

        // Owner delete succeeds
        $this->actingAs($owner)->delete(route('ai.conversations.destroy', $conv))->assertRedirect(route('ai.index'));
        $this->assertDatabaseMissing('ai_conversations', ['id' => $conv->id]);
    }
}
