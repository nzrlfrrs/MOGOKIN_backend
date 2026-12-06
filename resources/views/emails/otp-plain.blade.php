@php
    $purposeValue = $purpose ?? 'login';
    $ttl = (int) ($ttlMinutes ?? 5);
    $headingText = $heading ?? \App\Mail\OtpVerificationMail::purposeHeading($purposeValue);
    $activityText = $activityLabel ?? \App\Mail\OtpVerificationMail::purposeActivity($purposeValue);
    $purposePhrase = \App\Mail\OtpVerificationMail::purposeLabel($purposeValue);
@endphp
MOGOKIN - {{ $headingText }}

Halo {{ $user->name }},

Masukkan 6 digit kode berikut di aplikasi MOGOKIN untuk {{ $purposePhrase }}:

    {{ $code }}

Detail Permintaan:
- Akun: {{ $user->email }}
- Aktivitas: {{ $activityText }}
- Masa berlaku: {{ $ttl }} menit (maks. 5 percobaan)

Jangan bagikan kode ini kepada siapa pun, termasuk pihak yang mengaku dari MOGOKIN. Jika Anda tidak meminta kode ini, cukup abaikan email ini.

(c) {{ date('Y') }} MOGOKIN - Bantuan Darurat Kendaraan 24/7
Email otomatis, mohon tidak membalas.
