<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - Market Databank</title>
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
        .auth-card {
            width: 100%;
            max-width: 440px;
            background: rgba(255, 255, 255, 0.96);
            border: 1px solid rgba(17, 24, 39, 0.08);
            border-radius: 20px;
            padding: 2rem;
            box-shadow: 0 22px 50px rgba(17, 24, 39, 0.1);
        }
        .brand-icon {
            width: 44px;
            height: 44px;
            border-radius: 10px;
            background: linear-gradient(135deg, #0d9488, #0f766e);
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 1rem;
        }
        .btn-teal {
            width: 100%;
            background: linear-gradient(135deg, #0d9488, #0f766e);
            color: #fff;
            border: none;
            padding: 0.75rem;
            border-radius: 10px;
            font-weight: 600;
        }
        .btn-teal:hover { color: #fff; box-shadow: 0 10px 24px rgba(13, 148, 136, 0.3); }
    </style>
</head>
<body>
    <div class="auth-card">
        <div class="brand-icon"><i class="fas fa-key"></i></div>
        <h2 style="font-family:'Space Grotesk Variable',sans-serif;font-weight:700;font-size:1.5rem;color:#1f2937;">Reset Password</h2>
        <p style="color:#64748b;font-size:0.9rem;">Enter your account email and we will send you a password reset link.</p>

        @if(session('status'))
            <div class="alert alert-success py-2 px-3" style="border-radius:10px;font-size:0.85rem;">
                <i class="fas fa-check-circle me-1"></i> {{ session('status') }}
            </div>
        @endif

        @if($errors->any())
            <div class="alert alert-danger py-2 px-3" style="border-radius:10px;font-size:0.85rem;">
                <i class="fas fa-exclamation-circle me-1"></i> {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('password.email') }}" class="mt-3">
            @csrf
            <div class="form-floating mb-3">
                <input type="email" class="form-control" id="email" name="email" value="{{ old('email') }}" placeholder="Email" required autofocus>
                <label for="email"><i class="fas fa-envelope me-1"></i> Email Address</label>
            </div>
            <button type="submit" class="btn btn-teal">Send Password Reset Link</button>
        </form>

        <p class="text-center mt-3 mb-0" style="font-size:0.88rem;">
            <a href="{{ route('login') }}" style="color:#0f766e;text-decoration:none;font-weight:600;">
                <i class="fas fa-arrow-left me-1"></i> Back to Login
            </a>
        </p>
    </div>
</body>
</html>
