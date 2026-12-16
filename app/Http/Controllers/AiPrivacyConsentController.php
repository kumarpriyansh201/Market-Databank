<?php

namespace App\Http\Controllers;

use App\Services\Ai\AiExternalProcessingConsent;
use App\Services\AuditLogger;
use Illuminate\Http\Request;

class AiPrivacyConsentController extends Controller
{
    public function store(Request $request, AiExternalProcessingConsent $consent)
    {
        $request->validate([
            'accept_external_processing' => 'required|accepted',
            'confirm_age_18' => 'required|accepted',
        ]);

        AuditLogger::log(
            'ai.external_processing_consent',
            'User accepted external AI processing disclosure and affirmed age 18 or older.',
            'AiExternalProcessingConsent',
            $request->user()->id,
            ['accepted' => true, 'provider' => config('ai.default_provider'), 'data_tier' => config('ai.hosted_data_tier')],
            $request->user(),
            $request
        );

        return back()->with('success', 'AI privacy consent saved. You can revoke it at any time.');
    }

    public function destroy(Request $request, AiExternalProcessingConsent $consent)
    {
        AuditLogger::log(
            'ai.external_processing_consent_revoked',
            'User revoked external AI processing consent.',
            'AiExternalProcessingConsent',
            $request->user()->id,
            ['accepted' => false],
            $request->user(),
            $request
        );

        return back()->with('success', 'AI privacy consent revoked. External generation will be blocked.');
    }
}
