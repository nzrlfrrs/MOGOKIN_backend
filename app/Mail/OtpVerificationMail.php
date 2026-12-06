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
        $subject = match ($this->purpose) {
            'registration' => 'Selesaikan Pendaftaran MOGOKIN Anda',
            'password_reset' => 'Setel Ulang Kata Sandi MOGOKIN Anda',
            default => 'Kode Verifikasi Masuk MOGOKIN',
        };

        // Asset logo dan ilustrasi disematkan langsung di template HTML via $message->embed()
        // agar tampil inline tanpa berubah menjadi file lampiran terpisah.
        return $this
            ->subject($subject)
            ->from(config('mail.from.address'), 'MOGOKIN')
            ->to($this->userEmail)
            ->view('emails.otp', [
                'code' => $this->code,
                'user' => (object) [
                    'name' => $this->userName,
                    'email' => $this->userEmail,
                ],
                'purpose' => $this->purpose,
                'ttlMinutes' => $this->ttlMinutes,
                'heading' => self::purposeHeading($this->purpose),
                'activityLabel' => self::purposeActivity($this->purpose),
                'headerTag' => self::purposeTag($this->purpose),
                'preheader' => self::purposePreheader($this->purpose, $this->code, $this->ttlMinutes),
            ])
            ->text('emails.otp-plain');
    }

    /**
     * Tujuan pengiriman dalam kalimat (untuk teks fallback + instruksi).
     */
    public static function purposeLabel(string $purpose): string
    {
        return self::purposeMeta($purpose)['label'];
    }

    /**
     * Judul utama kartu email sesuai tujuan permintaan OTP.
     */
    public static function purposeHeading(string $purpose): string
    {
        return self::purposeMeta($purpose)['heading'];
    }

    /**
     * Label aktivitas singkat pada tabel ringkasan transaksi OTP.
     */
    public static function purposeActivity(string $purpose): string
    {
        return self::purposeMeta($purpose)['activity'];
    }

    /**
     * Badge konteks singkat pada baris header kanan atas email.
     */
    public static function purposeTag(string $purpose): string
    {
        return self::purposeMeta($purpose)['tag'];
    }

    /**
     * Cuplikan preheader tersembunyi untuk preview inbox Gmail/Outlook.
     */
    public static function purposePreheader(string $purpose, string $code, int $ttlMinutes): string
    {
        return sprintf(
            '%s: %s. Berlaku %d menit.',
            self::purposeMeta($purpose)['preheaderPrefix'],
            $code,
            $ttlMinutes
        );
    }

    /**
     * Peta salinan pesan per tujuan OTP agar konsisten antara tampilan HTML dan teks.
     *
     * @return array{label: string, heading: string, activity: string, tag: string, preheaderPrefix: string}
     */
    private static function purposeMeta(string $purpose): array
    {
        return match ($purpose) {
            'registration' => [
                'label' => 'menyelesaikan pendaftaran',
                'heading' => 'Kode pendaftaran MOGOKIN Anda',
                'activity' => 'Pendaftaran akun MOGOKIN',
                'tag' => 'Verifikasi Pendaftaran',
                'preheaderPrefix' => 'Kode verifikasi pendaftaran MOGOKIN Anda',
            ],
            'password_reset' => [
                'label' => 'menyetel ulang kata sandi',
                'heading' => 'Kode reset sandi MOGOKIN Anda',
                'activity' => 'Reset kata sandi MOGOKIN',
                'tag' => 'Pemulihan Akun',
                'preheaderPrefix' => 'Kode reset kata sandi MOGOKIN Anda',
            ],
            default => [
                'label' => 'masuk ke akun',
                'heading' => 'Kode masuk MOGOKIN Anda',
                'activity' => 'Masuk ke akun MOGOKIN',
                'tag' => 'Keamanan Akun',
                'preheaderPrefix' => 'Kode verifikasi masuk MOGOKIN Anda',
            ],
        };
    }
}
