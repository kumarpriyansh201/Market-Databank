@extends('emails.layout')
@section('title', 'Market Price Alert Triggered - Market Databank')
@section('badge', 'Opt-In Price Alert')

@section('content')
    <h1 style="margin:0 0 12px 0;font-size:21px;line-height:1.3;color:#0f172a;font-weight:700;">
        Price Alert: {{ $assetSymbol }}
    </h1>

    <p style="margin:0 0 14px 0;">
        Hello {{ $userName }},
    </p>

    <p style="margin:0 0 16px 0;">
        Your opt-in threshold alert for <strong>{{ $assetName }} ({{ $assetSymbol }})</strong> triggered based on the latest synchronized market observation:
    </p>

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;margin-bottom:20px;">
        <tr>
            <td style="padding:14px 16px;font-size:14px;line-height:1.7;color:#1e293b;">
                <div><strong>Condition:</strong> {{ $conditionLabel }} <strong>{{ $targetFormatted }}</strong></div>
                <div><strong>Observed Price:</strong> <span style="color:#0f766e;font-weight:700;">{{ $observedFormatted }}</span></div>
                <div><strong>Data State:</strong> {{ $freshnessLabel }}</div>
                <div><strong>Source:</strong> {{ $sourceName }}</div>
                <div><strong>Observed At:</strong> {{ $observedAt }}</div>
            </td>
        </tr>
    </table>

    <table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin:18px 0;">
        <tr>
            <td align="center" style="border-radius:8px;background-color:#0d9488;">
                <a href="{{ $actionUrl }}" target="_blank" style="display:inline-block;padding:11px 22px;font-size:14px;font-weight:600;color:#ffffff;text-decoration:none;border-radius:8px;">
                    View Asset Details
                </a>
            </td>
        </tr>
    </table>
@endsection

@section('security_note')
    <strong>Informational Notice:</strong> You opted into email notifications for this alert (respecting your {{ $cooldownMinutes }}-minute cooldown). You can pause email delivery anytime from your Price Alerts page. Market quotes are informational only and not investment advice.
@endsection
