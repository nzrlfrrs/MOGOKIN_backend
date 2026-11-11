Halo {{ $user->name }},

Gunakan kode berikut untuk {{ \App\Mail\OtpVerificationMail::purposeLabel($purpose ?? 'login') }} di MOGOKIN:

    {{ $code }}

Kode ini berlaku selama {{ $ttlMinutes ?? 5 }} menit. Jangan bagikan kode ini kepada siapa pun.

Jika Anda tidak memintanya, abaikan email ini.

MOGOKIN Roadside Assistance
&copy; 2026
