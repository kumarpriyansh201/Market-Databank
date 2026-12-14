<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

class AuditLogger
{
    private const SENSITIVE_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'token',
        'remember_token',
        'secret',
        'api_key',
        'google_id',
    ];

    public static function log(
        string $action,
        string $description,
        ?string $resourceType = null,
        ?int $resourceId = null,
        array $metadata = [],
        ?User $actor = null,
        ?Request $request = null
    ): AuditLog {
        $actor ??= auth()->user();
        $request ??= request();

        $sanitizedMeta = self::sanitizeMetadata($metadata);

        return AuditLog::create([
            'user_id' => $actor?->id,
            'actor_name' => $actor?->name ?? 'System',
            'actor_role' => $actor?->role ?? 'system',
            'action' => $action,
            'resource_type' => $resourceType,
            'resource_id' => $resourceId,
            'description' => mb_substr($description, 0, 500),
            'metadata' => empty($sanitizedMeta) ? null : $sanitizedMeta,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() ? mb_substr($request->userAgent(), 0, 500) : null,
        ]);
    }

    private static function sanitizeMetadata(array $metadata): array
    {
        $clean = [];
        foreach ($metadata as $key => $value) {
            if (in_array(strtolower((string) $key), self::SENSITIVE_KEYS, true)) {
                continue;
            }
            $clean[$key] = is_array($value) ? self::sanitizeMetadata($value) : $value;
        }

        return $clean;
    }
}
