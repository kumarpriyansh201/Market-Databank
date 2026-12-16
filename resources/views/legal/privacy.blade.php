@extends('layouts.guest')

@section('title', 'Privacy Notice - Market Databank')

@section('content')
<div class="container py-5" id="mainContent">
    <header class="page-header mb-4">
        <h1>Privacy Notice</h1>
        <p class="text-muted mb-0">How this educational and portfolio application handles information.</p>
        <small class="text-muted">Last reviewed: 14 December 2026</small>
    </header>

    <div class="card-modern surface-card"><div class="card-body-custom legal-copy">
        <p><strong>Project status.</strong> Market Databank is a portfolio/educational application, not a represented commercial service. Its behavior depends on the environment and integrations configured by the person operating a particular copy. This notice describes the features present in this codebase; verify it against the deployed configuration before public use.</p>

        <h2>Information handled</h2>
        <ul>
            <li><strong>Account and profile information:</strong> name, email address, password hash, role and account status; optional profile information such as phone, biography and avatar; verification and authentication identifiers/timestamps.</li>
            <li><strong>Google sign-in:</strong> when enabled and chosen, Google OAuth returns account attributes used to sign in or link an account (such as provider identifier, email, name and available profile image). Google handles its own OAuth data under its policies.</li>
            <li><strong>Email and verification:</strong> the configured SMTP service may receive an email address and the message necessary to deliver verification, password-reset, password-setup, or explicitly enabled alert emails.</li>
            <li><strong>Sessions and cookies:</strong> Laravel uses session and CSRF-related cookies to maintain sign-in and protect forms. Session data and retention depend on the operator’s Laravel configuration.</li>
            <li><strong>Application activity:</strong> saved datasets, watchlists, price alerts, submitted datasets, approvals, reports, audit events and preferences are associated with accounts where the feature requires it.</li>
            <li><strong>AI assistant:</strong> conversation and message records are stored by the application. When an AI request is made, the prompt and relevant context may be sent to the AI provider configured by the operator. For Gemini API unpaid services, Google may use submitted content and responses to improve products, and human reviewers may process them; do not submit sensitive, confidential, or personal information. Paid Gemini API processing has different terms. The operator must disclose the selected provider and applicable processing before enabling AI.</li>
        </ul>

        <h2>External market and content providers</h2>
        <p>Market and agriculture features may request and store symbols, query parameters, quote/history data, mandi observations or public RSS headlines from configured providers. Provider requests are made by the server; provider terms determine permitted display, storage, export and AI use. This notice does not grant any provider rights. Demonstration dataset records are labeled and excluded from factual analytics and AI answers by default; a user may explicitly opt into demo records where offered.</p>

        <h2>Retention and account-related requests</h2>
        <p>Application records are retained in the configured database and storage until an operator deletes or replaces them or applies another retention process. This codebase does not establish a universal retention period, automatic backup-expiry schedule, or self-service account deletion workflow. Deleting a record in the application may not immediately remove copies in backups, logs, email systems or third-party services. The operator must provide an appropriate private request channel and handle access, correction or deletion requests for the deployment.</p>

        <h2>Third-party dependencies</h2>
        <p>Google OAuth, SMTP delivery, configured AI and market APIs, and public news feeds are independent services with their own terms, privacy practices and availability. Their use may involve processing outside the application host. Locally bundled interface libraries and fonts are included in the frontend build; external service calls remain subject to their provider terms.</p>

        <h2>Founder/operator review required</h2>
        <p>Before public deployment, the operator must confirm the production data flows, AI provider and email processor, hosting/backups, retention rules, request contact channel, and applicable jurisdiction-specific disclosures. This project notice is not legal advice and is not a claim of certification or legal compliance.</p>
    </div></div>
</div>
@endsection
