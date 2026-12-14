@extends('emails.layout')
@section('title', 'Reset Your Password - Market Databank')
@section('badge', 'Security Reset')

@section('content')
    <h1 style="margin:0 0 12px 0;font-size:21px;line-height:1.3;color:#0f172a;font-weight:700;">
        Password Reset Request
    </h1>

    <p style="margin:0 0 14px 0;">
        Hello {{ $userName }},
    </p>

    <p style="margin:0 0 18px 0;">
        We received a request to reset the password for your Market Databank account. Click the button below to choose a new password.
    </p>

    <table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin:22px 0;">
        <tr>
            <td align="center" style="border-radius:8px;background-color:#0d9488;">
                <a href="{{ $actionUrl }}" target="_blank" style="display:inline-block;padding:12px 24px;font-size:15px;font-weight:600;color:#ffffff;text-decoration:none;border-radius:8px;">
                    Reset Password
                </a>
            </td>
        </tr>
    </table>

    <p style="margin:0 0 12px 0;font-size:13.5px;color:#475569;">
        This password reset link is single-use and expires in <strong>{{ $expireMinutes }} minutes</strong>.
    </p>

    <p style="margin:0 0 8px 0;font-size:13px;color:#64748b;">
        If the button above does not work, copy and paste this URL into your browser:
    </p>
    <p style="margin:0;font-size:12px;word-break:break-all;color:#0f766e;background:#f0fdfa;padding:10px 12px;border-radius:6px;border:1px solid #ccfbf1;">
        {{ $actionUrl }}
    </p>
@endsection

@section('security_note')
    <strong>Security Notice:</strong> If you did not request a password reset, you can safely ignore this message — your current password remains unchanged. Never share this reset link with anyone.
@endsection
