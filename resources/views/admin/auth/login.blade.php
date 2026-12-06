<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Login Administrator - MOGOKIN</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo.png') }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        :root {
            --color-navy: #0B1B33;
            --color-navy-mid: #102544;
            --color-navy-hover: #142D52;
            --color-brand-red: #E11D2E;
            --color-neutral-0: #FFFFFF;
            --color-neutral-50: #F8FAFC;
            --color-neutral-100: #F1F5F9;
            --color-neutral-200: #E2E8F0;
            --color-neutral-300: #CBD5E1;
            --color-neutral-500: #64748B;
            --color-neutral-600: #475569;
            --color-neutral-700: #334155;
            --color-green-bg: #F0FDF4;
            --color-green-border: #BBF7D0;
            --color-green-text: #166534;
            --color-amber-bg: #FFFBEB;
            --color-amber-border: #FDE68A;
            --color-amber-text: #92400E;
            --color-red-bg: #FEF2F2;
            --color-red-border: #FECACA;
            --color-red-text: #991B1B;
        }

        *, *::before, *::after {
            box-sizing: border-box;
        }

        html, body {
            margin: 0;
            padding: 0;
            min-height: 100dvh;
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            color: var(--color-navy);
            background-color: var(--color-neutral-0);
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }

        a, button, input[type="checkbox"], label[for] {
            cursor: pointer;
        }

        .login-shell {
            min-height: 100dvh;
            width: 100%;
            display: grid;
            grid-template-columns: minmax(420px, 47%) minmax(420px, 53%);
            background-color: var(--color-neutral-0);
        }

        /* Panel Kiri: Identitas & Showcase Operasional */
        .login-showcase {
            position: relative;
            background: linear-gradient(155deg, #091529 0%, #0B1B33 52%, #12294B 100%);
            color: #FFFFFF;
            padding: clamp(24px, 3.4vh, 44px) clamp(28px, 3.8vw, 56px);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: clamp(18px, 2.8vh, 32px);
            overflow: hidden;
        }

        .login-showcase::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--color-brand-red) 0%, #F43F5E 48%, rgba(225, 29, 46, 0) 100%);
            pointer-events: none;
        }

        .showcase-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        .brand-lockup {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
        }

        .brand-mark-box {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.14);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 4px;
            flex-shrink: 0;
        }

        .brand-mark-box--light {
            background: var(--color-navy);
            border-color: var(--color-navy);
        }

        .brand-wordmark {
            font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
            font-size: 20px;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: #FFFFFF;
            line-height: 1;
        }

        .brand-wordmark--dark {
            color: var(--color-navy);
        }

        .badge-admin {
            background-color: var(--color-brand-red);
            color: #FFFFFF;
            font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.06em;
            padding: 3px 9px;
            border-radius: 9999px;
            display: inline-flex;
            align-items: center;
            line-height: 1.2;
        }

        .showcase-center {
            display: flex;
            flex-direction: column;
            gap: clamp(16px, 2.5vh, 24px);
            max-width: 520px;
            width: 100%;
            margin: auto 0;
        }

        .showcase-media {
            border-radius: 16px;
            overflow: hidden;
            background: #0F2342;
            outline: 1px solid rgba(255, 255, 255, 0.12);
            outline-offset: -1px;
            box-shadow: 0 20px 36px -14px rgba(3, 10, 24, 0.55);
        }

        .showcase-media img {
            width: 100%;
            aspect-ratio: 16 / 10;
            max-height: clamp(175px, 33vh, 300px);
            height: auto;
            display: block;
            object-fit: cover;
        }

        .showcase-copy {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .showcase-title {
            font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
            font-size: clamp(20px, 1.7vw, 25px);
            font-weight: 800;
            letter-spacing: -0.02em;
            line-height: 1.25;
            margin: 0;
            color: #FFFFFF;
            text-wrap: balance;
        }

        .showcase-desc {
            font-size: clamp(13px, 0.95vw, 14px);
            line-height: 1.55;
            color: #CBD5E1;
            margin: 0;
            text-wrap: pretty;
        }

        .capability-list {
            list-style: none;
            margin: 2px 0 0;
            padding: 14px 0 0;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            display: grid;
            gap: 10px;
        }

        .capability-item {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 13px;
            line-height: 1.4;
            color: #E2E8F0;
        }

        .capability-icon {
            width: 22px;
            height: 22px;
            border-radius: 6px;
            background: rgba(225, 29, 46, 0.18);
            border: 1px solid rgba(244, 63, 94, 0.32);
            color: #FDA4AF;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .showcase-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding-top: 12px;
            border-top: 1px solid rgba(255, 255, 255, 0.08);
            font-size: 12px;
            color: #94A3B8;
        }

        /* Panel Kanan: Formulir Autentikasi */
        .login-form-pane {
            background: var(--color-neutral-0);
            padding: clamp(24px, 4vh, 48px) clamp(24px, 4vw, 56px);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
        }

        .login-form-inner {
            width: 100%;
            max-width: 404px;
            display: flex;
            flex-direction: column;
        }

        .form-brand-row {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: clamp(20px, 3vh, 30px);
        }

        .form-heading {
            margin-bottom: clamp(18px, 2.6vh, 26px);
        }

        .form-heading h1 {
            font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
            font-size: clamp(22px, 1.9vw, 26px);
            font-weight: 800;
            letter-spacing: -0.025em;
            line-height: 1.22;
            margin: 0 0 8px 0;
            color: var(--color-navy);
        }

        .form-heading p {
            font-size: 14px;
            line-height: 1.55;
            color: var(--color-neutral-600);
            margin: 0;
            text-wrap: pretty;
        }

        .alert-box {
            padding: 12px 14px;
            border-radius: 12px;
            font-size: 13px;
            line-height: 1.45;
            margin-bottom: 20px;
            display: flex;
            align-items: flex-start;
            gap: 10px;
        }

        .alert-error {
            background-color: var(--color-red-bg);
            border: 1px solid var(--color-red-border);
            color: var(--color-red-text);
        }

        .alert-success {
            background-color: var(--color-green-bg);
            border: 1px solid var(--color-green-border);
            color: var(--color-green-text);
        }

        .alert-info {
            background-color: var(--color-amber-bg);
            border: 1px solid var(--color-amber-border);
            color: var(--color-amber-text);
        }

        .field-group {
            margin-bottom: 18px;
        }

        .field-label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: var(--color-neutral-700);
            margin-bottom: 7px;
        }

        .input-shell {
            position: relative;
            display: flex;
            align-items: center;
            width: 100%;
        }

        .input-leading-icon {
            position: absolute;
            left: 14px;
            color: var(--color-neutral-500);
            display: inline-flex;
            pointer-events: none;
        }

        .input-control {
            width: 100%;
            min-height: 46px;
            padding: 11px 14px 11px 42px;
            border: 1.5px solid var(--color-neutral-300);
            border-radius: 12px;
            font-size: 14px;
            font-family: inherit;
            color: var(--color-navy);
            background-color: var(--color-neutral-0);
            transition: border-color 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease;
        }

        .input-control::placeholder {
            color: var(--color-neutral-500);
            opacity: 0.78;
        }

        .input-control:hover {
            border-color: #94A3B8;
        }

        .input-control:focus {
            outline: none;
            border-color: var(--color-navy);
            box-shadow: 0 0 0 3px rgba(11, 27, 51, 0.12);
        }

        .password-input-wrapper {
            position: relative;
            display: flex;
            align-items: center;
            width: 100%;
        }

        .password-input-wrapper .input-control {
            padding-right: 48px;
        }

        .toggle-password-btn {
            position: absolute;
            right: 6px;
            width: 36px;
            height: 36px;
            background: transparent;
            border: none;
            padding: 0;
            color: var(--color-neutral-500);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 9px;
            transition: color 0.15s ease, background-color 0.15s ease;
        }

        .toggle-password-btn:hover {
            color: var(--color-navy);
            background-color: var(--color-neutral-100);
        }

        .toggle-password-btn:focus-visible {
            outline: 2px solid var(--color-navy);
            outline-offset: 1px;
        }

        .remember-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin: 4px 0 22px;
        }

        .remember-label {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            min-height: 32px;
            font-size: 13.5px;
            color: var(--color-neutral-600);
            user-select: none;
        }

        .remember-label input {
            width: 16px;
            height: 16px;
            margin: 0;
            accent-color: var(--color-navy);
            border-radius: 4px;
        }

        .btn-submit {
            width: 100%;
            min-height: 48px;
            padding: 12px 20px;
            background-color: var(--color-navy);
            color: #FFFFFF;
            border: none;
            border-radius: 12px;
            font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
            font-size: 14.5px;
            font-weight: 700;
            letter-spacing: -0.01em;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: background-color 0.15s ease, transform 0.08s ease, box-shadow 0.15s ease;
            box-shadow: 0 8px 18px -6px rgba(11, 27, 51, 0.34);
        }

        .btn-submit:hover:not(:disabled) {
            background-color: var(--color-navy-hover);
        }

        .btn-submit:active:not(:disabled) {
            transform: scale(0.99);
        }

        .btn-submit:focus-visible {
            outline: 2px solid var(--color-brand-red);
            outline-offset: 2px;
        }

        .btn-submit:disabled {
            opacity: 0.72;
            cursor: not-allowed;
        }

        .login-footer {
            margin-top: clamp(22px, 3vh, 32px);
            padding-top: 18px;
            border-top: 1px solid var(--color-neutral-200);
            text-align: center;
            font-size: 12px;
            line-height: 1.55;
            color: var(--color-neutral-500);
        }

        /* Laptop kompak dengan layar 1366x768 @ 125% DPI (~614px tinggi efektif) */
        @media (max-height: 670px) and (min-width: 960px) {
            .login-showcase {
                padding: 20px 32px;
                gap: 14px;
            }
            .showcase-center {
                gap: 14px;
            }
            .showcase-media img {
                max-height: 185px;
            }
            .capability-list {
                display: none;
            }
            .login-form-pane {
                padding: 20px 36px;
            }
            .form-brand-row {
                margin-bottom: 16px;
            }
            .form-heading {
                margin-bottom: 16px;
            }
            .field-group {
                margin-bottom: 14px;
            }
            .remember-row {
                margin: 2px 0 16px;
            }
            .login-footer {
                margin-top: 18px;
                padding-top: 14px;
            }
        }

        /* Tablet & Mobile (< 960px): kartu bersih terpusat */
        @media (max-width: 959px) {
            body {
                background-color: var(--color-neutral-50);
            }
            .login-shell {
                grid-template-columns: 1fr;
                background-color: var(--color-neutral-50);
                padding: 24px 16px;
                align-items: center;
                justify-items: center;
            }
            .login-showcase {
                display: none;
            }
            .login-form-pane {
                width: 100%;
                max-width: 448px;
                border-radius: 20px;
                border: 1px solid var(--color-neutral-200);
                box-shadow: 0 18px 36px -14px rgba(11, 27, 51, 0.1);
                padding: 32px 24px;
            }
            .input-control {
                font-size: 16px;
            }
        }
    </style>
</head>
<body>
    <main class="login-shell">
        <section class="login-showcase" aria-label="Ringkasan Portal Administrator MOGOKIN">
            <div class="showcase-top">
                <div class="brand-lockup">
                    <div class="brand-mark-box">
                        <img src="{{ asset('images/logo.png') }}" alt="MOGOKIN Logo" width="26" height="26" style="width: 26px; height: 26px; object-fit: contain;">
                    </div>
                    <span class="brand-wordmark">MOGOKIN</span>
                    <span class="badge-admin">ADMIN</span>
                </div>
            </div>

            <div class="showcase-center">
                <div class="showcase-media">
                    <img
                        src="{{ asset('images/illustration_admin_login.png') }}"
                        alt="Ilustrasi monitoring sebaran armada dan layanan darurat MOGOKIN"
                        width="960"
                        height="600"
                        fetchpriority="high"
                    >
                </div>

                <div class="showcase-copy">
                    <h2 class="showcase-title">Pusat Kendali Layanan Darurat MOGOKIN</h2>
                    <p class="showcase-desc">
                        Pantau sebaran montir siaga, kelola verifikasi bengkel mitra, dan awasi seluruh transaksi secara terpusat.
                    </p>
                </div>

                <ul class="capability-list">
                    <li class="capability-item">
                        <span class="capability-icon" aria-hidden="true">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12" /></svg>
                        </span>
                        <span>Peta radar bengkel siaga dan pesanan darurat aktif</span>
                    </li>
                    <li class="capability-item">
                        <span class="capability-icon" aria-hidden="true">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12" /></svg>
                        </span>
                        <span>Verifikasi berkas legalitas mitra dan tagihan komisi 10%</span>
                    </li>
                    <li class="capability-item">
                        <span class="capability-icon" aria-hidden="true">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12" /></svg>
                        </span>
                        <span>Rekonsiliasi transaksi 90/10 dan laporan cetak A4</span>
                    </li>
                </ul>
            </div>

            <div class="showcase-footer">
                <span>PBL-202601-07 Polines</span>
                <span>Portal Administrator v1.6.18</span>
            </div>
        </section>

        <section class="login-form-pane" aria-label="Formulir Masuk Administrator">
            <div class="login-form-inner">
                <div class="form-brand-row">
                    <div class="brand-mark-box brand-mark-box--light">
                        <img src="{{ asset('images/logo.png') }}" alt="MOGOKIN Logo" width="24" height="24" style="width: 24px; height: 24px; object-fit: contain;">
                    </div>
                    <span class="brand-wordmark brand-wordmark--dark">MOGOKIN</span>
                    <span class="badge-admin">ADMIN</span>
                </div>

                <div class="form-heading">
                    <h1>Masuk ke Portal Internal</h1>
                    <p>Gunakan kredensial resmi administrator untuk mengelola layanan MOGOKIN.</p>
                </div>

                @if(session('success'))
                    <div class="alert-box alert-success" role="status">
                        <svg width="18" height="18" viewBox="0 0 20 20" fill="currentColor" style="flex-shrink: 0; margin-top: 1px;" aria-hidden="true">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
                        </svg>
                        <span>{{ session('success') }}</span>
                    </div>
                @elseif(!empty($sessionExpired))
                    <div class="alert-box alert-info" role="status">
                        <svg width="18" height="18" viewBox="0 0 20 20" fill="currentColor" style="flex-shrink: 0; margin-top: 1px;" aria-hidden="true">
                            <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd" />
                        </svg>
                        <span>Sesi administrator Anda telah berakhir. Silakan masuk kembali untuk melanjutkan.</span>
                    </div>
                @endif

                @if($errors->any())
                    <div class="alert-box alert-error" role="alert">
                        <svg width="18" height="18" viewBox="0 0 20 20" fill="currentColor" style="flex-shrink: 0; margin-top: 1px;" aria-hidden="true">
                            <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd" />
                        </svg>
                        <div style="flex-grow: 1;">
                            @foreach($errors->all() as $error)
                                <div>{{ $error }}</div>
                            @endforeach
                        </div>
                    </div>
                @endif

                <form id="admin-login-form" action="{{ route('admin.login.post') }}" method="POST">
                    @csrf

                    <div class="field-group">
                        <label for="email" class="field-label">Email Administrator</label>
                        <div class="input-shell">
                            <span class="input-leading-icon" aria-hidden="true">
                                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <rect x="2" y="4" width="20" height="16" rx="2" />
                                    <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7" />
                                </svg>
                            </span>
                            <input
                                type="email"
                                id="email"
                                name="email"
                                value="{{ old('email') }}"
                                required
                                autofocus
                                autocomplete="email"
                                placeholder="Masukkan email administrator"
                                class="input-control"
                            >
                        </div>
                    </div>

                    <div class="field-group">
                        <label for="password" class="field-label">Kata Sandi</label>
                        <div class="password-input-wrapper">
                            <span class="input-leading-icon" aria-hidden="true">
                                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <rect x="3" y="11" width="18" height="11" rx="2" ry="2" />
                                    <path d="M7 11V7a5 5 0 0 1 10 0v4" />
                                </svg>
                            </span>
                            <input
                                type="password"
                                id="password"
                                name="password"
                                required
                                autocomplete="current-password"
                                placeholder="••••••••"
                                class="input-control"
                            >
                            <button
                                type="button"
                                id="btn-toggle-password"
                                class="toggle-password-btn"
                                onclick="toggleAdminPassword()"
                                aria-label="Lihat atau sembunyikan kata sandi"
                                aria-pressed="false"
                            >
                                <svg id="eye-open-icon" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                    <circle cx="12" cy="12" r="3"></circle>
                                </svg>
                                <svg id="eye-closed-icon" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display: none;" aria-hidden="true">
                                    <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path>
                                    <line x1="1" y1="1" x2="23" y2="23"></line>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <div class="remember-row">
                        <label class="remember-label" for="remember">
                            <input type="checkbox" id="remember" name="remember" value="1" {{ old('remember') ? 'checked' : '' }}>
                            <span>Ingat sesi saya</span>
                        </label>
                    </div>

                    <button type="submit" id="btn-login-submit" class="btn-submit">
                        Masuk ke Dashboard
                    </button>
                </form>

                <footer class="login-footer">
                    &copy; {{ date('Y') }} MOGOKIN. Hak Cipta Dilindungi.<br>
                    Khusus Staf &amp; Administrator Terotorisasi.
                </footer>
            </div>
        </section>
    </main>

    <script>
        function toggleAdminPassword() {
            const passwordInput = document.getElementById('password');
            const toggleBtn = document.getElementById('btn-toggle-password');
            const eyeOpen = document.getElementById('eye-open-icon');
            const eyeClosed = document.getElementById('eye-closed-icon');
            if (!passwordInput) return;

            const isHidden = passwordInput.type === 'password';
            passwordInput.type = isHidden ? 'text' : 'password';
            if (toggleBtn) toggleBtn.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
            if (eyeOpen) eyeOpen.style.display = isHidden ? 'none' : 'block';
            if (eyeClosed) eyeClosed.style.display = isHidden ? 'block' : 'none';
        }

        const loginForm = document.getElementById('admin-login-form');
        const submitBtn = document.getElementById('btn-login-submit');
        if (loginForm && submitBtn) {
            loginForm.addEventListener('submit', function () {
                submitBtn.disabled = true;
                submitBtn.textContent = 'Memverifikasi...';
            });
        }

        @if(session('success'))
        try {
            window.localStorage.setItem('mogokin_admin_logout_at', String(Date.now()));
        } catch (e) {}
        @endif
    </script>
</body>
</html>
