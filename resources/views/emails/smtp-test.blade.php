@extends('emails.layout')
@section('title', 'SMTP Connectivity Verified - Market Databank')
@section('badge', 'SMTP Verification')

@section('content')
    <h1 style="margin:0 0 12px 0;font-size:21px;line-height:1.3;color:#0f172a;font-weight:700;">
        Gmail SMTP Delivery Verified
    </h1>

    <p style="margin:0 0 14px 0;">
        This message confirms that Market Databank successfully connected to Gmail SMTP over STARTTLS and delivered a branded HTML transactional email.
    </p>

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;margin-bottom:18px;">
        <tr>
            <td style="padding:12px 16px;font-size:13.5px;line-height:1.6;color:#334155;">
                <div><strong>Application:</strong> {{ config('app.name') }}</div>
                <div><strong>SMTP Host:</strong> {{ $smtpHost }}:{{ $smtpPort }}</div>
                <div><strong>Sent Timestamp:</strong> {{ $sentAt }}</div>
            </td>
        </tr>
    </table>

    <p style="margin:0;font-size:13.5px;color:#475569;">
        Please reply in chat once you confirm this email arrived in your inbox.
    </p>
@endsection

@section('security_note')
    <strong>Security Notice:</strong> This diagnostic email contains zero credentials, passwords, or authentication tokens.
@endsection
