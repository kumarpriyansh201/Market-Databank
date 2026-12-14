@extends('layouts.guest')

@section('title', 'Terms of Use - Market Databank')

@section('content')
<div class="container py-5" id="mainContent">
    <header class="page-header mb-4">
        <h1>Terms of Use</h1>
        <p class="text-muted mb-0">Conditions for this educational and portfolio application.</p>
        <small class="text-muted">Last reviewed: 14 December 2026</small>
    </header>

    <div class="card-modern surface-card"><div class="card-body-custom legal-copy">
        <p><strong>Purpose.</strong> Market Databank is provided for educational, portfolio demonstration and informational research purposes. It is not investment, legal, tax or other professional advice, and it does not recommend any security, commodity, transaction or strategy.</p>

        <h2>Market information and limitations</h2>
        <p>Quotes, exchange rates, commodity observations and headlines may be delayed, end-of-day, incomplete, stale or unavailable. Values, units, timestamps, exchange identity and provider licensing notices should be checked against the original source before use. Demonstration datasets are examples, not verified market observations; they are labeled as demonstration data and should not be represented as facts.</p>

        <h2>Third-party provider rights</h2>
        <p>Provider terms govern their data and content and may restrict public display, redistribution, downloads, commercial use, storage, or transmission to AI services. The application applies provider-specific controls, but those controls do not replace a license or permission. Do not copy, publish, export or commercially use provider data unless the applicable terms and your authorization permit it. Legal pages do not override those restrictions.</p>

        <h2>User responsibilities and dataset submissions</h2>
        <ul>
            <li>Use the application lawfully, protect account credentials and provide accurate account information.</li>
            <li>Submit only data you have authority to provide and that may be stored, reviewed, displayed, exported and processed for the requested feature. Include accurate source, date, unit and provenance details; do not invent sources or mark unverified information as verified.</li>
            <li>Do not upload confidential, personal, sensitive, unlawfully obtained, copyrighted or contract-restricted material unless you have permission for the relevant processing and sharing.</li>
            <li>Do not attempt unauthorized access, interfere with the service, submit malicious files, or use the AI assistant to bypass access controls or provider restrictions.</li>
            <li>Submitted material may be subject to validation, moderation, approval, rejection or removal. Submission does not guarantee publication.</li>
        </ul>

        <h2>Intellectual property and redistribution</h2>
        <p>Third-party libraries, fonts, market data, headlines, images and other content remain subject to their respective licenses and rights. A displayed attribution is not a grant of redistribution rights. No license to third-party data is provided by this application. Rights in the application code are determined by the applicable repository license and law; do not assume that data, generated reports or provider content may be redistributed merely because the code is visible.</p>

        <h2>Service availability and changes</h2>
        <p>This portfolio application may change or become unavailable without notice. Integrations depend on configuration, quotas and third-party services. The operator may restrict accounts, submissions or provider data to protect users, the application or applicable provider terms.</p>

        <h2>Founder/operator review required</h2>
        <p>This is draft informational text for the portfolio application, not a negotiated contract or legal advice. The founder/operator must review and adapt it for the actual host, provider licenses, user base and applicable law before public or commercial operation.</p>
    </div></div>
</div>
@endsection
