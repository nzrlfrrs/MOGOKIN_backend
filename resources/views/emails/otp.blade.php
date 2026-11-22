<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="color-scheme" content="light dark">
    <meta name="supported-color-schemes" content="light dark">
    <title>Kode Verifikasi Masuk MOGOKIN</title>
</head>
<body style="margin:0; padding:0; width:100%; background-color:#F5F7FA; font-family:'Plus Jakarta Sans',-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">
    <div role="presentation" style="margin:0; padding:0; background-color:#F5F7FA;">

        {{-- ===== OUTER WRAPPER: max-width 480, centered ===== --}}
        <div role="presentation" style="margin:0 auto; padding:0; max-width:480px; width:100%;">

            {{-- ===== HEADER ===== --}}
            <div style="background-color:#0B1B33; padding:28px 24px 24px 24px; text-align:center;">
                <img src="cid:logo_mogokin_red.png"
                     alt="MOGOKIN"
                     width="56" height="56"
                     style="display:inline-block; width:56px; height:56px; border-radius:14px; background:#FFFFFF; padding:6px; vertical-align:middle; border:0; outline:none; text-decoration:none;">
                <div style="margin-top:14px;">
                    <span style="display:inline-block; color:#FFFFFF; font-size:16px; font-weight:800; letter-spacing:1.5px; text-decoration:none;">MOGOKIN</span>
                </div>
                <p style="margin:6px 0 0; color:#94A3B8; font-size:11px; font-weight:500; letter-spacing:0.4px; line-height:1.4;">Your Roadside Assistance Partner</p>
            </div>

            {{-- ===== HERO ILLUSTRASI ===== --}}
            <div style="background-color:#FFFFFF; border-bottom:1px solid #E2E8F0; line-height:0; overflow:hidden;">
                <img src="cid:illustration_hero.png"
                     alt="Ilustrasi bantuan darurat kendaraan MOGOKIN"
                     width="480" height="180"
                     style="display:block; width:100%; height:auto; max-height:180px; object-fit:cover; object-position:center; border:0; outline:none; text-decoration:none;">
            </div>

            {{-- ===== CONTENT ===== --}}
            <div style="background-color:#FFFFFF; padding:40px 32px 0 32px;">

                {{-- Heading + Greeting --}}
                <div style="text-align:center; padding-bottom:28px; border-bottom:1px solid #F1F5F9;">
                    <h1 style="margin:0 0 10px; color:#0B1B33; font-size:22px; font-weight:800; line-height:1.3; letter-spacing:-0.4px;">Verifikasi Identitas Anda</h1>
                    <p style="margin:0; color:#64748B; font-size:14px; line-height:1.65;">Halo, <strong style="color:#0B1B33; font-weight:700;">{{ $user->name }}</strong>.<br>
                    Gunakan kode di bawah ini untuk {{ \App\Mail\OtpVerificationMail::purposeLabel($purpose ?? 'login') }}.</p>
                </div>

                {{-- ===== OTP CARD ===== --}}
                <div style="padding:32px 16px 8px 16px;">
                    <div style="background-color:#0B1B33; border-radius:16px; padding:32px 24px; text-align:center;">
                        <div style="color:#E5242A; font-size:11px; font-weight:800; letter-spacing:2.5px; margin-bottom:16px;">KODE VERIFIKASI</div>
                        <div style="font-family:'Courier New',Courier,monospace; font-size:36px; font-weight:800; letter-spacing:10px; line-height:1.2; color:#FFFFFF; padding:0 8px;">{{ $code }}</div>
                        <div style="margin-top:20px;">
                            <span style="display:inline-block; background-color:#12243D; border:1px solid #1E3A5F; color:#94A3B8; font-size:12px; font-weight:600; padding:6px 16px; border-radius:999px;">
                                Berlaku {{ $ttlMinutes ?? 5 }} menit
                            </span>
                        </div>
                    </div>
                </div>

                {{-- ===== INSTRUCTIONS ===== --}}
                <div style="padding:8px 16px 0 16px;">
                    <div style="background-color:#F5F7FA; border:1px solid #E2E8F0; border-radius:12px; padding:18px 20px;">
                        <p style="margin:0; color:#334155; font-size:13px; line-height:1.75;">
                            <strong style="color:#0B1B33; font-weight:700;">Cara menggunakan kode:</strong><br>
                            Buka aplikasi MOGOKIN &rarr; masukkan 6 digit kode di atas &rarr; selesai.
                        </p>
                    </div>
                </div>

                {{-- ===== SECURITY NOTICE ===== --}}
                <div style="padding:12px 16px 28px 16px;">
                    <div style="border-left:3px solid #E5242A; background-color:#FEF2F2; border-radius:0 8px 8px 0; padding:12px 16px;">
                        <p style="margin:0; color:#991B1B; font-size:12px; line-height:1.6;">
                            <strong style="font-weight:700;">Jaga kerahasiaan kode.</strong>
                            Jangan bagikan kode verifikasi ini kepada siapa pun. Jika Anda tidak memintanya, abaikan email ini.
                        </p>
                    </div>
                </div>
            </div>

            {{-- ===== FOOTER ===== --}}
            <div style="background-color:#0B1B33; padding:28px 32px; text-align:center; border-top:3px solid #E5242A;">
                <div style="color:#F5F7FA; font-size:13px; font-weight:800; letter-spacing:1px; margin-bottom:4px;">MOGOKIN</div>
                <div style="color:#94A3B8; font-size:11px; margin-bottom:12px;">Roadside Assistance</div>
                <div style="color:#475569; font-size:10px; line-height:1.7;">
                    &copy; 2026 MOGOKIN Roadside Assistance. Hak cipta dilindungi.<br>
                    Email ini dikirim otomatis oleh sistem. Jangan membalas email ini.
                </div>
            </div>

        </div>

    </div>
</body>
</html>
