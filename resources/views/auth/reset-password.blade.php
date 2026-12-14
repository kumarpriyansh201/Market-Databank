<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Set New Password - Market Databank</title>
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
        .brand-icon {
            width: 44px; height: 44px; border-radius: 10px;
            background: linear-gradient(135deg, #0d9488, #0f766e);
            color: #fff; display: flex; align-items: center; justify-content: center; margin-bottom: 1rem;
        }
        .password-toggle { position: relative; }
        .password-toggle .toggle-btn {
            position: absolute; right: 12px; top: 50%; transform: translateY(-50%);
            background: none; border: none; cursor: pointer; color: #64748b; font-size: 0.95rem; z-index: 10;
        }
        .password-toggle .toggle-btn:hover { color: #0d9488; }
        .password-toggle .form-control { padding-right: 2.5rem; }
    </style>
</head>
<body>
    <div class="auth-card">
        <div class="brand-icon"><i class="fas fa-lock"></i></div>
        <h2 style="font-family:'Space Grotesk Variable',sans-serif;font-weight:700;font-size:1.5rem;color:#1f2937;">Choose a New Password</h2>
        <p style="color:#64748b;font-size:0.9rem;">Enter your email and a strong new password below.</p>

        @if($errors->any())
            <div class="alert alert-danger py-2 px-3" style="border-radius:10px;font-size:0.85rem;">
                <ul class="mb-0 ps-3">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('password.update') }}" class="mt-3">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <div class="form-floating mb-3">
                <input type="email" class="form-control" id="email" name="email" value="{{ old('email', $email) }}" placeholder="Email" required autofocus>
                <label for="email">Email Address</label>
            </div>
            <div class="form-floating mb-3 password-toggle">
                <input type="password" class="form-control" id="password" name="password" placeholder="New Password" required>
                <label for="password">New Password (min 8 chars)</label>
                <button type="button" class="toggle-btn" data-toggle-password="password" aria-label="Toggle password visibility"><i class="fas fa-eye"></i></button>
            </div>
            <div class="form-floating mb-4 password-toggle">
                <input type="password" class="form-control" id="password_confirmation" name="password_confirmation" placeholder="Confirm Password" required>
                <label for="password_confirmation">Confirm New Password</label>
                <button type="button" class="toggle-btn" data-toggle-password="password_confirmation" aria-label="Toggle confirmation password visibility"><i class="fas fa-eye"></i></button>
            </div>
            <button type="submit" class="btn btn-teal">Reset Password</button>
        </form>
    </div>
    <script nonce="@cspNonce">
        document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const f = document.getElementById(this.getAttribute('data-toggle-password'));
                const i = this.querySelector('i');
                if (!f || !i) return;
                if (f.type === 'password') {
                    f.type = 'text';
                    i.classList.replace('fa-eye', 'fa-eye-slash');
                } else {
                    f.type = 'password';
                    i.classList.replace('fa-eye-slash', 'fa-eye');
                }
            });
        });
    </script>
</body>
</html>
