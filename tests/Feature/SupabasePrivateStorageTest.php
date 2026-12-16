<?php

namespace Tests\Feature;

use App\Services\SupabasePrivateStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SupabasePrivateStorageTest extends TestCase
{
    public function test_private_bucket_upload_and_download_are_server_proxied(): void
    {
        config([
            'services.supabase.url' => 'https://example-project.supabase.co',
            'services.supabase.storage_bucket' => 'private-academic-uploads',
            'services.supabase.storage_private_bucket' => true,
            'services.supabase.service_role_key' => 'test-service-role-key',
        ]);

        Http::fake([
            '*.supabase.co/storage/v1/object/*' => Http::sequence()
                ->push('', 200)
                ->push('private-file-content', 200, ['Content-Type' => 'application/pdf']),
        ]);

        $storage = app(SupabasePrivateStorage::class);
        $path = $storage->store('reports/test.pdf', UploadedFile::fake()->createWithContent('test.pdf', 'private-file-content'));

        $this->assertSame('supabase://reports/test.pdf', $path);
        $this->assertSame([
            'body' => 'private-file-content',
            'content_type' => 'application/pdf',
        ], $storage->retrieve('reports/test.pdf'));
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer test-service-role-key'));
    }

    public function test_private_storage_rejects_path_traversal_and_public_bucket_configuration(): void
    {
        config([
            'services.supabase.url' => 'https://example-project.supabase.co',
            'services.supabase.storage_bucket' => 'private-academic-uploads',
            'services.supabase.storage_private_bucket' => false,
            'services.supabase.service_role_key' => 'test-service-role-key',
        ]);

        $storage = app(SupabasePrivateStorage::class);
        $this->assertFalse($storage->configured());
        $this->expectException(\RuntimeException::class);
        $storage->retrieve('../untrusted.pdf');
    }
}
