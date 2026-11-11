<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class OtpVerificationMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public string $code,
        public string $userName,
        public string $userEmail,
        public string $purpose = 'login',
        public int $ttlMinutes = 5,
    ) {}

    public function build()
    {
        $basePath = public_path('emails');
        $subject = match ($this->purpose) {
            'registration' => 'Selesaikan Pendaftaran MOGOKIN Anda',
            'password_reset' => 'Setel Ulang Kata Sandi MOGOKIN Anda',
            default => 'Kode Verifikasi Masuk MOGOKIN',
        };

        $base = $this
            ->subject($subject)
            ->from(config('mail.from.address'), 'MOGOKIN Roadside')
            ->to($this->userEmail)
            ->view('emails.otp', [
                'code' => $this->code,
                'user' => (object) [
                    'name' => $this->userName,
                    'email' => $this->userEmail,
                ],
                'purpose' => $this->purpose,
                'ttlMinutes' => $this->ttlMinutes,
            ])
            ->attach($basePath.'/logo_mogokin_red.png', [
                'as' => 'logo_mogokin_red.png',
                'mime' => 'image/png',
            ])
            ->attach($basePath.'/illustration_hero.png', [
                'as' => 'illustration_hero.png',
                'mime' => 'image/png',
            ]);

        return $base->text('emails.otp-plain');
    }

    /**
     * Tujuan pengiriman dalam kalimat (untuk teks fallback + instruksi).
     */
    public static function purposeLabel(string $purpose): string
    {
        return match ($purpose) {
            'registration' => 'menyelesaikan pendaftaran',
            'password_reset' => 'menyetel ulang kata sandi',
            default => 'masuk ke akun',
        };
    }
}
