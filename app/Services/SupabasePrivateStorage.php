<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Server-side access to an explicitly private Supabase Storage bucket. */
class SupabasePrivateStorage
{
    public function configured(): bool
    {
        return filled(config('services.supabase.url'))
            && filled(config('services.supabase.storage_bucket'))
            && filled(config('services.supabase.service_role_key'))
            && config('services.supabase.storage_private_bucket', false);
    }

    public function store(string $path, UploadedFile $file): ?string
    {
        $path = $this->safePath($path);
        $content = file_get_contents($file->getRealPath());
        if ($content === false) {
            return null;
        }

        $response = $this->request()
            ->withBody($content, $file->getMimeType() ?: 'application/octet-stream')
            ->withHeaders(['x-upsert' => 'false'])
            ->post($this->objectUrl($path));

        return $response->successful() ? 'supabase://' . $path : null;
    }

    /** @return array{body:string, content_type:string}|null */
    public function retrieve(string $path): ?array
    {
        $response = $this->request()->get($this->objectUrl($this->safePath($path), authenticated: true));
        if (!$response->successful()) {
            return null;
        }

        return [
            'body' => $response->body(),
            'content_type' => (string) ($response->header('Content-Type') ?: 'application/octet-stream'),
        ];
    }

    public function exists(string $path): bool
    {
        return $this->retrieve($path) !== null;
    }

    public function delete(string $path): bool
    {
        $path = $this->safePath($path);
        $response = $this->request()->delete(
            rtrim((string) config('services.supabase.url'), '/') . '/storage/v1/object/' . rawurlencode((string) config('services.supabase.storage_bucket')),
            ['prefixes' => [$path]]
        );

        return $response->successful();
    }

    public function localTempCopy(string $path): string
    {
        $object = $this->retrieve($path);
        if (!$object) {
            throw new RuntimeException('Private upload is unavailable.');
        }

        $tempPath = tempnam(sys_get_temp_dir(), 'md-import-');
        if ($tempPath === false) {
            throw new RuntimeException('Could not prepare private upload for processing.');
        }

        try {
            if (file_put_contents($tempPath, $object['body'], LOCK_EX) === false) {
                throw new RuntimeException('Could not prepare private upload for processing.');
            }
        } catch (\Throwable $exception) {
            if (is_file($tempPath)) {
                @unlink($tempPath);
            }
            throw $exception;
        }

        return $tempPath;
    }

    private function request()
    {
        if (!$this->configured()) {
            throw new RuntimeException('Private upload storage is not configured.');
        }

        $key = (string) config('services.supabase.service_role_key');

        return Http::acceptJson()
            ->asJson()
            ->withHeaders(['apikey' => $key, 'Authorization' => 'Bearer ' . $key])
            ->connectTimeout(5)
            ->timeout(30);
    }

    private function objectUrl(string $path, bool $authenticated = false): string
    {
        $bucket = rawurlencode((string) config('services.supabase.storage_bucket'));
        $encodedPath = implode('/', array_map('rawurlencode', explode('/', $path)));
        $access = $authenticated ? 'authenticated' : '';

        return rtrim((string) config('services.supabase.url'), '/') . '/storage/v1/object/'
            . ($access !== '' ? $access . '/' : '') . $bucket . '/' . $encodedPath;
    }

    private function safePath(string $path): string
    {
        $path = trim(str_replace('\\', '/', $path), '/');
        if ($path === '' || str_contains($path, "\0") || in_array('..', explode('/', $path), true)) {
            throw new RuntimeException('Invalid private upload path.');
        }

        return $path;
    }
}
