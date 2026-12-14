<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Market Databank')</title>
</head>
<body style="margin:0;padding:0;background-color:#f4f1ea;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1c1917;-webkit-font-smoothing:antialiased;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#f4f1ea;padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:600px;background-color:#ffffff;border:1px solid #e7dfd1;border-radius:14px;overflow:hidden;box-shadow:0 4px 18px rgba(15,23,42,0.06);">
                    <!-- Branded Header -->
                    <tr>
                        <td style="background:linear-gradient(135deg,#0f172a 0%,#0f766e 100%);background-color:#0f766e;padding:22px 28px;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                                <tr>
                                    <td style="color:#ffffff;font-size:20px;font-weight:700;letter-spacing:-0.2px;">
                                        Market Databank
                                    </td>
                                    <td align="right" style="color:#99f6e4;font-size:12px;font-weight:600;text-transform:uppercase;letter-spacing:0.6px;">
                                        @yield('badge', 'Account Notice')
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Body Content -->
                    <tr>
                        <td style="padding:28px;font-size:15px;line-height:1.6;color:#334155;">
                            @yield('content')
                        </td>
                    </tr>

                    <!-- Security Notice -->
                    <tr>
                        <td style="padding:0 28px 24px 28px;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#f8fafc;border:1px solid #e2e8f0;border-left:4px solid #0d9488;border-radius:8px;">
                                <tr>
                                    <td style="padding:12px 16px;font-size:12.5px;line-height:1.5;color:#475569;">
                                        @yield('security_note', 'Security Notice: Market Databank will never ask for your password, OTP, or API credentials by email. Do not share verification or reset links with anyone.')
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td style="background-color:#f8fafc;border-top:1px solid #e7dfd1;padding:16px 28px;font-size:12px;line-height:1.5;color:#64748b;text-align:center;">
                            &copy; {{ date('Y') }} Market Databank Platform &middot; Automated Transactional Notice
                            <br>
                            Sent to {{ $recipientEmail ?? 'your registered address' }} from {{ config('app.url') }}
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
