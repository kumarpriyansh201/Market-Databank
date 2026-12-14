<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureHostedDemoFeature
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        if (config('hosted_demo.enabled') && !config("hosted_demo.{$feature}", false)) {
            return response()->view('errors.hosted-demo-feature', [
                'feature' => match ($feature) {
                    'email_enabled' => 'Email delivery',
                    'uploads_enabled' => 'Persistent file uploads',
                    default => 'This operation',
                },
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        return $next($request);
    }
}
