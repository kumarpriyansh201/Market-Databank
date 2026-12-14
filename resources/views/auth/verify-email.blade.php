<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Email - Market Databank</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])




    <style nonce="@cspNonce">
        body {
            font-family: 'Manrope Variable', sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
            background:
                radial-gradient(circle at 12% 10%, rgba(13, 148, 136, 0.14), transparent 28%),
                radial-gradient(circle at 88% 90%, rgba(249, 115, 22, 0.12), transparent 26%),
                #fdfcf9;
        }
        .verify-card {
            width: 100%;
            max-width: 480px;
            background: rgba(255, 255, 255, 0.96);
            border: 1px solid rgba(17, 24, 39, 0.08);
            border-radius: 20px;
            padding: 2rem;
            box-shadow: 0 22px 50px rgba(17, 24, 39, 0.1);
        }
        .brand-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            background: linear-gradient(135deg, #0d9488, #0f766e);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
            margin-bottom: 1rem;
        }
        .btn-teal {
            background: linear-gradient(135deg, #0d9488, #0f766e);
            color: #fff;
            border: none;
            padding: 0.7rem 1.25rem;
            border-radius: 10px;
            font-weight: 600;
        }
        .btn-teal:hover { color: #fff; box-shadow: 0 10px 24px rgba(13, 148, 136, 0.3); }
    </style>
</head>
<body>
    <div class="verify-card">
        <div class="brand-icon"><i class="fas fa-envelope-open-text"></i></div>
        <h2 style="font-family:'Space Grotesk Variable',sans-serif;font-weight:700;font-size:1.5rem;color:#1f2937;">Verify Your Email Address</h2>
        <p style="color:#64748b;font-size:0.92rem;line-height:1.6;">
            Thanks for signing up for Market Databank! Before getting started, please verify your email address (<strong>{{ auth()->user()->email }}</strong>) by clicking the verification link we sent you.
        </p>

        @if(session('status') === 'verification-link-sent')
            <div class="alert alert-success py-2 px-3" style="border-radius:10px;font-size:0.85rem;">
                <i class="fas fa-check-circle me-1"></i>
                A new verification link has been sent to your email address.
            </div>
        @endif

        @if($errors->any())
            <div class="alert alert-danger py-2 px-3" style="border-radius:10px;font-size:0.85rem;">
                <i class="fas fa-exclamation-circle me-1"></i>
                {{ $errors->first() }}
            </div>
        @endif

        <div class="d-flex justify-content-between align-items-center gap-2 mt-4 flex-wrap">
            <form method="POST" action="{{ route('verification.send') }}">
                @csrf
                <button type="submit" class="btn btn-teal">
                    <i class="fas fa-paper-plane me-1"></i> Resend Verification Email
                </button>
            </form>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="btn btn-outline-secondary" style="border-radius:10px;">
                    <i class="fas fa-sign-out-alt me-1"></i> Logout
                </button>
            </form>
        </div>
    </div>
</body>
</html>
