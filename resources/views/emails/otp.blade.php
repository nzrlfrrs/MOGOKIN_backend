@php
    $purposeValue = $purpose ?? 'login';
    $ttl = (int) ($ttlMinutes ?? 5);
    $headingText = $heading ?? \App\Mail\OtpVerificationMail::purposeHeading($purposeValue);
    $activityText = $activityLabel ?? \App\Mail\OtpVerificationMail::purposeActivity($purposeValue);
    $tagText = $headerTag ?? \App\Mail\OtpVerificationMail::purposeTag($purposeValue);
    $preheaderText = $preheader ?? \App\Mail\OtpVerificationMail::purposePreheader($purposeValue, (string) ($code ?? ''), $ttl);
    $purposePhrase = \App\Mail\OtpVerificationMail::purposeLabel($purposeValue);

    $logoPath = public_path('emails/logo_mogokin_red.png');
    $heroPath = public_path('emails/illustration_otp_hero.png');
    $logoSrc = (isset($message) && is_file($logoPath)) ? $message->embed($logoPath) : '';
    $heroSrc = (isset($message) && is_file($heroPath)) ? $message->embed($heroPath) : '';
@endphp
<!DOCTYPE html>
<html lang="id" xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="format-detection" content="telephone=no,address=no,email=no,date=no,url=no">
    <title>{{ $headingText }} - MOGOKIN</title>
    <style type="text/css">
        body, table, td, p, a, span, h1 {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
        }
        table {
            border-spacing: 0;
        }
        img {
            -ms-interpolation-mode: bicubic;
            border: 0;
            outline: none;
            text-decoration: none;
        }
        @media only screen and (max-width: 480px) {
            .email-canvas {
                padding: 16px 10px !important;
            }
            .email-pad {
                padding-left: 16px !important;
                padding-right: 16px !important;
            }
            .otp-bar-cell {
                padding: 12px !important;
            }
            .otp-badge-cell {
                padding: 12px 12px 12px 0 !important;
            }
            .otp-code {
                font-size: 25px !important;
                letter-spacing: 0.14em !important;
            }
        }
    </style>
</head>
<body style="margin:0; padding:0; background-color:#F1F5F9; -webkit-text-size-adjust:100%; -ms-text-size-adjust:100%;">
    <!-- Preheader tersembunyi untuk cuplikan inbox klien email -->
    <div style="display:none; font-size:1px; color:#F1F5F9; line-height:1px; max-height:0; max-width:0; opacity:0; overflow:hidden; mso-hide:all;">
        {{ $preheaderText }}&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;
    </div>

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width:100%; background-color:#F1F5F9;">
        <tr>
            <td align="center" class="email-canvas" style="padding:24px 12px; background-color:#F1F5F9;">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width:100%; max-width:520px; background-color:#FFFFFF; border:1px solid #E2E8F0; border-radius:16px; border-collapse:separate; border-spacing:0; overflow:hidden;">
                    <!-- Garis aksen atas merah MOGOKIN -->
                    <tr>
                        <td style="height:4px; line-height:4px; font-size:0; background-color:#E53935;">&nbsp;</td>
                    </tr>
                    <!-- Top Brand Bar -->
                    <tr>
                        <td class="email-pad" style="padding:16px 24px 14px 24px; background-color:#FFFFFF; border-bottom:1px solid #F1F5F9;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                                <tr>
                                    <td align="left" valign="middle">
                                        <table role="presentation" cellspacing="0" cellpadding="0" border="0">
                                            <tr>
                                                @if ($logoSrc !== '')
                                                    <td valign="middle" style="padding-right:8px;">
                                                        <img src="{{ $logoSrc }}" alt="Logo MOGOKIN" width="29" height="24" style="display:block; width:29px; height:24px; border:0;">
                                                    </td>
                                                @endif
                                                <td valign="middle" style="color:#0A1A36; font-size:15.5px; font-weight:800; letter-spacing:0.02em;">
                                                    MOGOKIN
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                    <td align="right" valign="middle" style="color:#475569; font-size:12px; font-weight:600;">
                                        {{ $tagText }}
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Above-the-fold Urgent OTP Zone -->
                    <tr>
                        <td class="email-pad" style="padding:20px 24px 16px 24px; text-align:left; background-color:#FFFFFF;">
                            <h1 style="margin:0 0 6px 0; color:#0A1A36; font-size:19px; font-weight:800; line-height:1.3; letter-spacing:-0.02em;">
                                {{ $headingText }}
                            </h1>
                            <p style="margin:0 0 16px 0; color:#475569; font-size:13.5px; line-height:1.55;">
                                Halo <strong style="color:#0A1A36; font-weight:700;">{{ $user->name }}</strong>, masukkan 6 digit kode ini di aplikasi MOGOKIN untuk {{ $purposePhrase }}:
                            </p>

                            <!-- Sharp Code Bar -->
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width:100%; background-color:#F8FAFC; border:1.5px solid #0A1A36; border-radius:12px; border-collapse:separate; border-spacing:0;">
                                <tr>
                                    <td class="otp-bar-cell" align="left" valign="middle" style="padding:14px 16px;">
                                        <span class="otp-code" style="font-family:'SFMono-Regular', Consolas, 'Liberation Mono', Menlo, Courier, monospace; font-variant-numeric:tabular-nums; color:#0A1A36; font-size:30px; font-weight:800; letter-spacing:0.18em; line-height:1.1; display:inline-block;">{{ $code }}</span>
                                    </td>
                                    <td class="otp-badge-cell" align="right" valign="middle" style="padding:14px 16px 14px 0;">
                                        <span style="display:inline-block; background-color:#FEE2E2; color:#B91C1C; font-size:11.5px; font-weight:700; padding:5px 10px; border-radius:6px; white-space:nowrap;">
                                            Berlaku {{ $ttl }} menit
                                        </span>
                                    </td>
                                </tr>
                            </table>

                            <!-- 3-Row Transaction Summary -->
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin-top:14px; border-top:1px solid #E2E8F0; border-bottom:1px solid #E2E8F0; font-size:12.5px;">
                                <tr>
                                    <td valign="top" style="padding:8px 0 4px 0; color:#475569; white-space:nowrap;">Akun</td>
                                    <td align="right" valign="top" style="padding:8px 0 4px 12px; color:#0A1A36; font-weight:600; word-break:break-word;">{{ $user->email }}</td>
                                </tr>
                                <tr>
                                    <td valign="top" style="padding:4px 0; color:#475569; white-space:nowrap;">Aktivitas</td>
                                    <td align="right" valign="top" style="padding:4px 0 4px 12px; color:#0A1A36; font-weight:600;">{{ $activityText }}</td>
                                </tr>
                                <tr>
                                    <td valign="top" style="padding:4px 0 8px 0; color:#475569; white-space:nowrap;">Masa berlaku</td>
                                    <td align="right" valign="top" style="padding:4px 0 8px 12px; color:#0A1A36; font-weight:600;">{{ $ttl }} menit (maks. 5 percobaan)</td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Framed OTP Illustration + Security Note -->
                    <tr>
                        <td class="email-pad" style="padding:2px 24px 22px 24px; text-align:left; background-color:#FFFFFF;">
                            @if ($heroSrc !== '')
                                <div style="border:1px solid #E2E8F0; border-radius:10px; overflow:hidden; line-height:0; font-size:0;">
                                    <img src="{{ $heroSrc }}" alt="Ilustrasi verifikasi kode OTP MOGOKIN" width="472" style="display:block; width:100%; height:auto; border:0;">
                                </div>
                            @endif
                            <p style="margin:14px 0 0 0; color:#475569; font-size:12px; line-height:1.6;">
                                Jangan bagikan kode ini kepada siapa pun, termasuk pihak yang mengaku dari MOGOKIN. Jika Anda tidak meminta kode untuk {{ $purposePhrase }}, cukup abaikan email ini.
                            </p>
                        </td>
                    </tr>
                </table>

                <!-- Minimalist Footer -->
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="width:100%; max-width:520px;">
                    <tr>
                        <td align="center" style="padding:14px 12px 4px 12px; color:#475569; font-size:11.5px; line-height:1.6;">
                            &copy; {{ date('Y') }} <strong style="color:#334155;">MOGOKIN</strong> &middot; Bantuan Darurat Kendaraan 24/7 &middot; Email otomatis, mohon tidak membalas.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
