<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiMessage extends Model
{
    protected $fillable = [
        'ai_conversation_id',
        'user_id',
        'role',
        'content',
        'structured_payload',
        'tool_trace',
        'provider_key',
        'model_name',
        'prompt_tokens',
        'completion_tokens',
        'latency_ms',
        'is_error',
    ];

    protected $casts = [
        'structured_payload' => 'array',
        'tool_trace' => 'array',
        'prompt_tokens' => 'integer',
        'completion_tokens' => 'integer',
        'latency_ms' => 'integer',
        'is_error' => 'boolean',
    ];

    public function conversation()
    {
        return $this->belongsTo(AiConversation::class, 'ai_conversation_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
