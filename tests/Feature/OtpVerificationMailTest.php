<?php

namespace Tests\Feature;

use App\Mail\OtpVerificationMail;
use Illuminate\Mail\SentMessage;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class OtpVerificationMailTest extends TestCase
{
    /**
     * Memastikan email OTP login memakai tata letak urgent-first, embed inline CID,
     * pengirim bersih, serta fallback teks tanpa entitas HTML.
     */
    public function test_login_otp_mail_renders_urgent_first_layout_with_inline_embeds_and_clean_plain_text(): void
    {
        $mail = new OtpVerificationMail(
            code: '482910',
            userName: 'Siti Rahmawati',
            userEmail: 'siti@mogokin.id',
            purpose: 'login',
            ttlMinutes: 5,
        );

        $mail->assertHasSubject('Kode Verifikasi Masuk MOGOKIN');
        $mail->assertFrom(config('mail.from.address'), 'MOGOKIN');
        $mail->assertTo('siti@mogokin.id');
        $this->assertEmpty($mail->attachments);

        $html = $mail->render();

        $codePos = strpos($html, '482910');
        $heroPos = strpos($html, 'Ilustrasi verifikasi kode OTP MOGOKIN');
        $this->assertNotFalse($codePos);
        $this->assertNotFalse($heroPos);
        $this->assertLessThan($heroPos, $codePos, 'Kode OTP harus muncul sebelum ilustrasi hero.');

        $mail->assertSeeInHtml('Kode masuk MOGOKIN Anda')
            ->assertSeeInHtml('Keamanan Akun')
            ->assertSeeInHtml('Masuk ke akun MOGOKIN')
            ->assertSeeInHtml('Berlaku 5 menit')
            ->assertSeeInHtml('5 menit (maks. 5 percobaan)')
            ->assertSeeInHtml('Kode verifikasi masuk MOGOKIN Anda: 482910. Berlaku 5 menit.')
            ->assertSeeInHtml('Logo MOGOKIN')
            ->assertSeeInHtml('Ilustrasi verifikasi kode OTP MOGOKIN')
            ->assertDontSeeInHtml('cid:illustration_hero.png')
            ->assertDontSeeInHtml('Roadside')
            ->assertDontSeeInHtml("\u{2014}");

        $this->assertSame(
            2,
            substr_count($html, 'src="data:image/png;base64,'),
            'Render browser/HTML harus menyematkan 2 gambar PNG inline (logo + ilustrasi OTP).'
        );

        $mail->assertSeeInText('MOGOKIN - Kode masuk MOGOKIN Anda')
            ->assertSeeInText('482910')
            ->assertSeeInText('Akun: siti@mogokin.id')
            ->assertSeeInText('Aktivitas: Masuk ke akun MOGOKIN')
            ->assertSeeInText('Masa berlaku: 5 menit (maks. 5 percobaan)')
            ->assertDontSeeInText('&copy;')
            ->assertDontSeeInText('Roadside')
            ->assertDontSeeInText("\u{2014}");

        // Pastikan MIME aktual yang dikirim ke transport memakai inline CID, bukan lampiran file terpisah.
        $sent = Mail::mailer('array')->send($mail);
        $this->assertInstanceOf(SentMessage::class, $sent);

        /** @var Email $symfonyEmail */
        $symfonyEmail = $sent->getOriginalMessage();
        $rawHtmlBody = (string) $symfonyEmail->getHtmlBody();
        $this->assertSame(2, preg_match_all('/src=["\']cid:[^"\']+["\']/i', $rawHtmlBody));
        $this->assertCount(2, $symfonyEmail->getAttachments());
        foreach ($symfonyEmail->getAttachments() as $part) {
            $this->assertSame('inline', $part->getDisposition());
        }
    }

    /**
     * Memastikan salinan dinamis untuk reset kata sandi dan pendaftaran akun tampil sesuai konteks.
     */
    public function test_otp_mail_adapts_dynamic_copy_for_password_reset_and_registration(): void
    {
        $resetMail = new OtpVerificationMail(
            code: '739204',
            userName: 'Budi Santoso',
            userEmail: 'budi@mogokin.id',
            purpose: 'password_reset',
            ttlMinutes: 10,
        );

        $resetMail->assertHasSubject('Setel Ulang Kata Sandi MOGOKIN Anda')
            ->assertSeeInHtml('Kode reset sandi MOGOKIN Anda')
            ->assertSeeInHtml('Pemulihan Akun')
            ->assertSeeInHtml('Reset kata sandi MOGOKIN')
            ->assertSeeInHtml('Berlaku 10 menit')
            ->assertSeeInHtml('10 menit (maks. 5 percobaan)')
            ->assertSeeInHtml('Kode reset kata sandi MOGOKIN Anda: 739204. Berlaku 10 menit.')
            ->assertSeeInText('MOGOKIN - Kode reset sandi MOGOKIN Anda')
            ->assertSeeInText('Aktivitas: Reset kata sandi MOGOKIN')
            ->assertSeeInText('Masa berlaku: 10 menit (maks. 5 percobaan)')
            ->assertDontSeeInText('&copy;');

        $regMail = new OtpVerificationMail(
            code: '195482',
            userName: 'Rani Putri',
            userEmail: 'rani@mogokin.id',
            purpose: 'registration',
            ttlMinutes: 5,
        );

        $regMail->assertHasSubject('Selesaikan Pendaftaran MOGOKIN Anda')
            ->assertSeeInHtml('Kode pendaftaran MOGOKIN Anda')
            ->assertSeeInHtml('Verifikasi Pendaftaran')
            ->assertSeeInHtml('Pendaftaran akun MOGOKIN')
            ->assertSeeInHtml('Berlaku 5 menit')
            ->assertSeeInHtml('Kode verifikasi pendaftaran MOGOKIN Anda: 195482. Berlaku 5 menit.')
            ->assertSeeInText('MOGOKIN - Kode pendaftaran MOGOKIN Anda')
            ->assertSeeInText('Aktivitas: Pendaftaran akun MOGOKIN')
            ->assertDontSeeInText('&copy;');
    }

    /**
     * Memastikan aset visual email di public/emails sudah sinkron dan ringan.
     */
    public function test_email_visual_assets_are_synced_and_optimized(): void
    {
        $logoPath = public_path('emails/logo_mogokin_red.png');
        $otpHeroPath = public_path('emails/illustration_otp_hero.png');
        $legacyHeroPath = public_path('emails/illustration_hero.png');

        $this->assertFileExists($logoPath);
        $this->assertFileExists($otpHeroPath);
        $this->assertFileDoesNotExist($legacyHeroPath);

        $sizeBytes = filesize($otpHeroPath);
        $this->assertIsInt($sizeBytes);
        $this->assertLessThan(250 * 1024, $sizeBytes);
    }
}
