<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Login Administrator — MOGOKIN</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo.png') }}">
    
    <!-- Tipografi Plus Jakarta Sans -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        :root {
            --color-navy: #0B1B33;
            --color-brand-red: #E11D2E;
            --color-neutral-0: #FFFFFF;
            --color-neutral-50: #F8FAFC;
            --color-neutral-100: #F1F5F9;
            --color-neutral-200: #E2E8F0;
            --color-neutral-300: #CBD5E1;
            --color-neutral-500: #64748B;
            --color-neutral-600: #475569;
            --color-neutral-700: #334155;
            --color-green: #16A34A;
            --color-green-bg: #F0FDF4;
            --color-amber: #D97706;
            --color-amber-bg: #FFFBEB;
        }

        *, *::before, *::after {
            box-sizing: border-box;
        }

        body {
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
            background-color: var(--color-neutral-50);
            color: var(--color-navy);
            min-height: 100vh;
            margin: 0;
            overflow-x: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .login-split-card {
            background-color: var(--color-neutral-0);
            border: 1px solid var(--color-neutral-200);
            border-radius: 20px;
            box-shadow: 0 18px 40px -12px rgba(11, 27, 51, 0.08), 0 8px 16px -8px rgba(11, 27, 51, 0.04);
            width: 100%;
            max-width: 900px;
            overflow: hidden;
            display: grid;
            grid-template-columns: 1.05fr 1fr;
        }

        .login-visual-panel {
            background: linear-gradient(160deg, #0B1B33 0%, #142B52 100%);
            padding: 28px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 18px;
            color: #FFFFFF;
        }

        .login-visual-frame {
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid rgba(255, 255, 255, 0.12);
            border-radius: 16px;
            padding: 10px;
            overflow: hidden;
        }

        .login-visual-frame img {
            width: 100%;
            max-height: 270px;
            aspect-ratio: 4 / 3;
            height: auto;
            display: block;
            border-radius: 10px;
            object-fit: cover;
        }

        .login-form-panel {
            padding: 32px 36px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        @media (max-width: 899px) {
            .login-split-card {
                grid-template-columns: 1fr;
                max-width: 440px;
            }

            .login-visual-panel {
                display: none;
            }

            .login-form-panel {
                padding: 32px 24px;
            }
        }

        .badge-admin {
            background-color: var(--color-brand-red);
            color: #FFFFFF;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.05em;
            padding: 3px 10px;
            border-radius: 9999px;
            display: inline-flex;
            align-items: center;
        }

        .input-control {
            width: 100%;
            padding: 12px 16px;
            border: 1px solid var(--color-neutral-200);
            border-radius: 12px;
            font-size: 14px;
            font-family: inherit;
            color: var(--color-navy);
            outline: none;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
            box-sizing: border-box;
            background-color: var(--color-neutral-0);
        }

        .input-control::placeholder {
            color: var(--color-neutral-500);
            opacity: 0.7;
        }

        .input-control:focus {
            border-color: var(--color-navy);
            box-shadow: 0 0 0 3px rgba(11, 27, 51, 0.1);
        }

        .password-input-wrapper {
            position: relative;
            display: flex;
            align-items: center;
            width: 100%;
        }

        .password-input-wrapper .input-control {
            padding-right: 46px;
        }

        .toggle-password-btn {
            position: absolute;
            right: 10px;
            background: transparent;
            border: none;
            padding: 6px;
            cursor: pointer;
            color: var(--color-neutral-500);
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 8px;
            transition: color 0.15s ease, background-color 0.15s ease;
        }

        .toggle-password-btn:hover {
            color: var(--color-navy);
            background-color: var(--color-neutral-100);
        }

        .toggle-password-btn:focus-visible {
            outline: 2px solid var(--color-navy);
        }

        .btn-submit {
            width: 100%;
            padding: 14px 20px;
            background-color: var(--color-navy);
            color: #FFFFFF;
            border: none;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.15s ease, transform 0.05s ease;
            box-shadow: 0 4px 6px -1px rgba(11, 27, 51, 0.1);
        }

        .btn-submit:hover {
            background-color: #071223;
        }

        .btn-submit:active {
            transform: scale(0.99);
        }

        .alert-error {
            background-color: #FEF2F2;
            border: 1px solid #FECACA;
            color: #991B1B;
            padding: 12px 16px;
            border-radius: 12px;
            font-size: 13px;
            margin-bottom: 24px;
            display: flex;
            align-items: flex-start;
            gap: 10px;
        }

        .alert-success {
            background-color: var(--color-green-bg);
            border: 1px solid #BBF7D0;
            color: #166534;
            padding: 12px 16px;
            border-radius: 12px;
            font-size: 13px;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
    </style>
</head>
<body>
    <div style="width: 100%; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; box-sizing: border-box;">
        <div class="login-split-card">
            <div class="login-visual-panel">
                <div class="login-visual-frame">
                    <img src="{{ asset('images/illustration_admin_login.png') }}" alt="Ilustrasi Monitoring Armada MOGOKIN">
                </div>
                <div>
                    <div style="display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 9999px; background: rgba(225, 29, 46, 0.18); color: #FCA5A5; font-size: 11px; font-weight: 700; letter-spacing: 0.04em; margin-bottom: 10px;">
                        MONITORING ARMADA REAL-TIME
                    </div>
                    <h2 style="font-size: 18px; font-weight: 700; margin: 0 0 6px 0; line-height: 1.35; color: #FFFFFF;">
                        Pusat Kendali Layanan Darurat MOGOKIN
                    </h2>
                    <p style="font-size: 13px; color: #CBD5E1; margin: 0; line-height: 1.55;">
                        Pantau sebaran montir siaga, kelola verifikasi bengkel mitra, dan awasi seluruh transaksi secara terpusat.
                    </p>
                </div>
            </div>

            <div class="login-form-panel">
            <!-- Header Logo & Badge Admin -->
            <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 28px;">
                <div style="display: flex; align-items: center; gap: 8px;">
                    <!-- Logo Icon Mogokin -->
                    <div style="width: 36px; height: 36px; background-color: var(--color-navy); border-radius: 8px; display: flex; align-items: center; justify-content: center; padding: 4px;">
                        <img src="{{ asset('images/logo.png') }}" alt="MOGOKIN Logo" style="width: 26px; height: 26px; object-fit: contain;">
                    </div>
                    <span style="font-size: 22px; font-weight: 800; letter-spacing: -0.02em; color: var(--color-navy);">MOGOKIN</span>
                </div>
                <span class="badge-admin">ADMIN</span>
            </div>

            <!-- Judul Form -->
            <div style="margin-bottom: 24px;">
                <h1 style="font-size: 20px; font-weight: 700; margin: 0 0 6px 0; color: var(--color-navy);">Masuk ke Portal Internal</h1>
                <p style="font-size: 13px; color: var(--color-neutral-500); margin: 0; line-height: 1.5;">Gunakan kredensial resmi administrator untuk mengelola layanan MOGOKIN.</p>
            </div>

            <!-- Pesan Berhasil (mis. setelah logout) -->
            @if(session('success'))
                <div class="alert-success">
                    <svg width="18" height="18" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
                    </svg>
                    <span>{{ session('success') }}</span>
                </div>
            @endif

            <!-- Pesan Galat -->
            @if($errors->any())
                <div class="alert-error">
                    <svg width="18" height="18" viewBox="0 0 20 20" fill="currentColor" style="flex-shrink: 0; margin-top: 1px;">
                        <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd" />
                    </svg>
                    <div style="flex-grow: 1;">
                        @foreach($errors->all() as $error)
                            <div>{{ $error }}</div>
                        @endforeach
                    </div>
                </div>
            @endif

            <!-- Form Login -->
            <form action="{{ route('admin.login.post') }}" method="POST">
                @csrf

                <!-- Email -->
                <div style="margin-bottom: 20px;">
                    <label for="email" style="display: block; font-size: 13px; font-weight: 600; color: var(--color-neutral-700); margin-bottom: 8px;">Email Administrator</label>
                    <input type="email" id="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="email" placeholder="admin@mogokin.id" class="input-control">
                </div>

                <!-- Kata Sandi -->
                <div style="margin-bottom: 24px;">
                    <label for="password" style="display: block; font-size: 13px; font-weight: 600; color: var(--color-neutral-700); margin-bottom: 8px;">Kata Sandi</label>
                    <div class="password-input-wrapper">
                        <input type="password" id="password" name="password" required autocomplete="current-password" placeholder="••••••••" class="input-control">
                        <button type="button" id="btn-toggle-password" class="toggle-password-btn" onclick="toggleAdminPassword()" aria-label="Lihat atau sembunyikan kata sandi">
                            <svg id="eye-open-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                <circle cx="12" cy="12" r="3"></circle>
                            </svg>
                            <svg id="eye-closed-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display: none;">
                                <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path>
                                <line x1="1" y1="1" x2="23" y2="23"></line>
                            </svg>
                        </button>
                    </div>
                </div>

                <!-- Ingat Saya -->
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 24px;">
                    <label style="display: flex; align-items: center; gap: 8px; font-size: 13px; color: var(--color-neutral-600); cursor: pointer;">
                        <input type="checkbox" name="remember" value="1" {{ old('remember') ? 'checked' : '' }} style="width: 16px; height: 16px; accent-color: var(--color-navy); border-radius: 4px;">
                        <span>Ingat sesi saya</span>
                    </label>
                </div>

                <!-- Tombol Masuk -->
                <button type="submit" class="btn-submit">
                    Masuk ke Dashboard
                </button>
            </form>

            <!-- Footer Hak Cipta -->
            <div style="margin-top: 32px; padding-top: 20px; border-top: 1px solid var(--color-neutral-200); text-align: center;">
                <p style="font-size: 12px; color: var(--color-neutral-500); margin: 0;">
                    &copy; {{ date('Y') }} MOGOKIN. Hak Cipta Dilindungi.<br>
                    Khusus Staf & Administrator Terotorisasi.
                </p>
            </div>
            </div>
        </div>
    </div>

    <script>
        function toggleAdminPassword() {
            const passwordInput = document.getElementById('password');
            const eyeOpen = document.getElementById('eye-open-icon');
            const eyeClosed = document.getElementById('eye-closed-icon');
            if (!passwordInput) return;

            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                if (eyeOpen) eyeOpen.style.display = 'none';
                if (eyeClosed) eyeClosed.style.display = 'block';
            } else {
                passwordInput.type = 'password';
                if (eyeOpen) eyeOpen.style.display = 'block';
                if (eyeClosed) eyeClosed.style.display = 'none';
            }
        }
    </script>
</body>
</html>
