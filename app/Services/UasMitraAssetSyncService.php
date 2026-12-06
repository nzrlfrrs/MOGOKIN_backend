<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\ServiceRequest;
use App\Models\ServiceStatusLog;
use App\Models\User;
use App\Models\Verification;
use Illuminate\Support\Facades\Storage;

class UasMitraAssetSyncService
{
    /**
     * Sinkronisasi dokumen legalitas seluruh mitra (4 dokumen + NIK 16 digit)
     * tanpa mengubah verification_status yang sudah ada, diversifikasi avatar
     * yang hilang atau duplikat, serta pembersihan data inspeksi/diagnosis uji coba.
     *
     * @return array{mitras_synced: int, avatars_updated: int, orders_cleaned: int, logs_cleaned: int}
     */
    public function syncAll(): array
    {
        $stats = [
            'mitras_synced' => $this->syncAllMitraDocuments(),
            'avatars_updated' => $this->diversifyMissingOrDuplicateAvatars(),
            'orders_cleaned' => $this->cleanNyelenehOrderData(),
            'logs_cleaned' => $this->sanitizeLegacyStatusLogs(),
        ];

        return $stats;
    }

    private function syncAllMitraDocuments(): int
    {
        $workshops = $this->sortedAssets('workshops');
        $mechanics = $this->sortedAssets('mechanics');
        $mitras = User::where('role', 'mitra')->orderBy('id')->get();
        $localDisk = Storage::disk('local');
        $synced = 0;

        foreach ($mitras->values() as $idx => $mitra) {
            $verification = Verification::where('user_id', $mitra->id)
                ->latest('id')
                ->first();

            $isNew = false;
            if (! $verification) {
                $verification = new Verification([
                    'user_id' => $mitra->id,
                    'verification_status' => 'pending',
                ]);
                $isNew = true;
            }

            $nik = $this->ensureValidUniqueNik(
                $mitra->id,
                $verification->id_card_number,
                $verification->id
            );

            $mechanicPhotoPath = ! empty($mechanics)
                ? $mechanics[$idx % count($mechanics)]
                : null;
            $workshopSourcePath = ! empty($workshops)
                ? $workshops[$idx % count($workshops)]
                : null;

            $ktpPath = "verifications/uas_mitra_{$mitra->id}_ktp.jpg";
            $workshopPath = "verifications/uas_mitra_{$mitra->id}_workshop.jpg";
            $nibPath = "verifications/uas_mitra_{$mitra->id}_nib.png";
            $certPath = "verifications/uas_mitra_{$mitra->id}_cert.png";

            $localDisk->put($ktpPath, $this->renderKtpJpeg($mitra, $nik, $mechanicPhotoPath));

            if ($workshopSourcePath && is_file($workshopSourcePath)) {
                $localDisk->put($workshopPath, (string) file_get_contents($workshopSourcePath));
            } else {
                $localDisk->put($workshopPath, $this->renderFallbackWorkshopJpeg($mitra));
            }

            $localDisk->put($nibPath, $this->renderNibPng($mitra));
            $localDisk->put($certPath, $this->renderCertificatePng($mitra));

            $verification->id_card_number = $nik;
            $verification->id_card_photo = $ktpPath;
            $verification->workshop_photo = $workshopPath;
            $verification->business_permit = $nibPath;
            $verification->mechanic_certificate = $certPath;

            if ($isNew && $mitra->is_active && $verification->verification_status === 'pending') {
                $verification->verification_status = 'pending';
            }

            $verification->save();
            $synced++;
        }

        return $synced;
    }

    private function diversifyMissingOrDuplicateAvatars(): int
    {
        $mechanics = $this->sortedAssets('mechanics');
        $riders = $this->sortedAssets('riders');
        if (empty($mechanics) && empty($riders)) {
            return 0;
        }

        $publicDisk = Storage::disk('public');
        $users = User::whereIn('role', ['user', 'mitra'])->orderBy('id')->get();

        $userHashes = [];
        $hashCounts = [];
        foreach ($users as $user) {
            $raw = ltrim((string) ($user->profile_photo ?? ''), '/');
            if ($raw !== '' && $publicDisk->exists($raw)) {
                $hash = md5((string) $publicDisk->get($raw));
                $userHashes[$user->id] = $hash;
                $hashCounts[$hash] = ($hashCounts[$hash] ?? 0) + 1;
            }
        }

        $mitraIdx = 0;
        $riderIdx = 0;
        $updated = 0;

        foreach ($users as $user) {
            $pool = $user->role === 'mitra'
                ? (! empty($mechanics) ? $mechanics : $riders)
                : (! empty($riders) ? $riders : $mechanics);

            if (empty($pool)) {
                continue;
            }

            $slot = $user->role === 'mitra' ? $mitraIdx++ : $riderIdx++;
            $raw = ltrim((string) ($user->profile_photo ?? ''), '/');
            $exists = $raw !== '' && $publicDisk->exists($raw);
            $isGeneratedUas = str_starts_with($raw, 'avatars/uas_');
            $isDuplicateLegacy = $exists
                && ! $isGeneratedUas
                && (($hashCounts[$userHashes[$user->id] ?? ''] ?? 0) >= 2);

            if ($exists && ! $isDuplicateLegacy) {
                continue;
            }

            $source = $pool[$slot % count($pool)];
            if (! is_file($source)) {
                continue;
            }

            $targetPath = "avatars/uas_{$user->role}_{$user->id}.jpg";
            $publicDisk->put($targetPath, (string) file_get_contents($source));
            $user->forceFill(['profile_photo' => $targetPath])->save();
            $updated++;
        }

        return $updated;
    }

    private function cleanNyelenehOrderData(): int
    {
        $inspections = $this->sortedAssets('inspections');
        $publicDisk = Storage::disk('public');
        $orders = ServiceRequest::orderBy('id')->get();
        $cleaned = 0;

        foreach ($orders->values() as $idx => $order) {
            $dirty = false;
            $hadJunkDiagnosis = $this->isJunkDiagnosis($order->diagnosis);

            if ($hadJunkDiagnosis) {
                $order->diagnosis = $this->realisticDiagnosis($order->problem_type);
                $dirty = true;
            }

            if (! empty($inspections)) {
                $replacementSource = $inspections[$idx % count($inspections)];
                $currentPhotos = $order->inspection_photos;
                $newPhotos = [];
                $photosChanged = false;

                foreach ($currentPhotos as $pIdx => $path) {
                    $cleanPath = ltrim((string) $path, '/');
                    $shouldReplace = false;

                    if ($cleanPath === '' || preg_match('/^https?:\/\//i', $cleanPath) === 1) {
                        $newPhotos[] = $path;
                        continue;
                    }

                    if (! $publicDisk->exists($cleanPath)) {
                        $shouldReplace = true;
                    } else {
                        $bytes = $publicDisk->get($cleanPath);
                        if ($this->isScreenshotOrNyelenehImage($bytes, $cleanPath, $hadJunkDiagnosis)) {
                            $shouldReplace = true;
                        }
                    }

                    if ($shouldReplace) {
                        $slotSource = $inspections[($idx + $pIdx) % count($inspections)];
                        $target = "inspections/uas_inspection_{$order->id}_" . ($pIdx + 1) . '.jpg';
                        $publicDisk->put($target, (string) file_get_contents($slotSource));
                        $newPhotos[] = $target;
                        $photosChanged = true;
                    } else {
                        $newPhotos[] = $path;
                    }
                }

                // Pastikan order selesai dengan catatan diagnosis tetap memiliki foto inspeksi valid jika kolom ada
                if (! $photosChanged && $hadJunkDiagnosis && empty($newPhotos)) {
                    $target = "inspections/uas_inspection_{$order->id}_1.jpg";
                    $publicDisk->put($target, (string) file_get_contents($replacementSource));
                    $newPhotos = [$target];
                    $photosChanged = true;
                }

                if ($photosChanged) {
                    $order->inspection_photos = $newPhotos;
                    $order->inspection_photo = $newPhotos[0] ?? $order->inspection_photo;
                    $dirty = true;
                }
            }

            // Bersihkan problem_photo jika benar-benar berupa tangkapan layar ponsel
            $problemPath = ltrim((string) ($order->problem_photo ?? ''), '/');
            if ($problemPath !== '' && $publicDisk->exists($problemPath)) {
                $problemBytes = $publicDisk->get($problemPath);
                if ($this->isTallScreenshot($problemBytes) && ! empty($inspections)) {
                    $targetProblem = "problem_photos/uas_problem_{$order->id}.jpg";
                    $publicDisk->put($targetProblem, (string) file_get_contents($inspections[$idx % count($inspections)]));
                    $order->problem_photo = $targetProblem;
                    $dirty = true;
                }
            }

            if ($dirty) {
                $order->save();
                $cleaned++;
            }
        }

        return $cleaned;
    }

    private function sanitizeLegacyStatusLogs(): int
    {
        $logs = ServiceStatusLog::where(function ($q) {
            $q->where('notes', 'like', '%TRANSFER_BANK%')
                ->orWhere('notes', 'like', '%transfer_bank%')
                ->orWhere('notes', 'like', '%via CASH%')
                ->orWhere('notes', 'like', '%via cash%')
                ->orWhere('notes', 'like', '%via TUNAI%')
                ->orWhere('notes', 'like', '%menuju_lokasi%')
                ->orWhere('notes', 'like', '%menunggu_pembayaran%')
                ->orWhere('notes', 'like', '%mencari_montir%')
                ->orWhere('notes', 'like', 'Status diperbarui menjadi %');
        })->get();

        $cleaned = 0;
        foreach ($logs as $log) {
            $rawNotes = $log->getRawOriginal('notes');
            $sanitized = ServiceStatusLog::sanitizeNotes($rawNotes);
            if ($sanitized !== $rawNotes) {
                $log->notes = $sanitized;
                $log->save();
                $cleaned++;
            }
        }

        return $cleaned;
    }

    private function ensureValidUniqueNik(int $mitraId, ?string $currentNik, ?int $ignoreVerificationId): string
    {
        $trimmed = trim((string) $currentNik);
        if (preg_match('/^\d{16}$/', $trimmed) === 1) {
            $collision = Verification::where('id_card_number', $trimmed)
                ->when($ignoreVerificationId !== null, fn ($q) => $q->where('id', '!=', $ignoreVerificationId))
                ->exists();
            if (! $collision) {
                return $trimmed;
            }
        }

        $day = (($mitraId * 3) % 28) + 1;
        $month = ($mitraId % 12) + 1;
        $seq = ($mitraId * 7) % 9000;

        for ($attempt = 0; $attempt < 50; $attempt++) {
            $candidate = sprintf('337409%02d%02d88%04d', $day, $month, ($seq + $attempt) % 10000);
            $collision = Verification::where('id_card_number', $candidate)
                ->when($ignoreVerificationId !== null, fn ($q) => $q->where('id', '!=', $ignoreVerificationId))
                ->exists();
            if (! $collision) {
                return $candidate;
            }
        }

        return sprintf('337409%010d', (1000000000 + $mitraId) % 9999999999);
    }

    private function isJunkDiagnosis(?string $diagnosis): bool
    {
        $trimmed = trim((string) $diagnosis);
        if ($trimmed === '') {
            return false;
        }

        $lower = mb_strtolower($trimmed);
        $junkWords = [
            'bigger', 'tes', 'test', 'testing', 'coba', 'ok', 'oke', 'okey',
            'mantap', 'halo', 'hai', 'asdf', 'qwer', 'qwerty', 'aaa', 'bbb',
            'xxx', '123', '1234', 'dummy', 'sample', 'acak', 'apa', 'p',
        ];

        if (in_array($lower, $junkWords, true)) {
            return true;
        }

        if (mb_strlen($trimmed) < 5) {
            return true;
        }

        return preg_match('/^(tes+|test+|asdf+|qwer+|aaa+|bbb+|wkwk+|haha+)$/i', $lower) === 1;
    }

    private function realisticDiagnosis(?string $problemType): string
    {
        return match ($problemType) {
            'ban_bocor' => 'Ban belakang bocor tertusuk paku halus, dilakukan tambal tubeless press dan pengecekan tekanan angin standar.',
            'aki_mati' => 'Tegangan aki melemah di bawah 11,8V sehingga starter elektrik tidak berfungsi; dilakukan jumper darurat dan pengecekan pengisian kiprok.',
            'mesin_mogok' => 'Pengapian busi kotor serta suplai bahan bakar tersendat; dilakukan pembersihan busi, cek koil, dan penyetelan ruang bakar.',
            'overheat', 'panas_berlebih' => 'Sirkulasi cairan radiator berkurang dan terdapat sumbatan ringan pada selang pendingin; dilakukan pengurasan dan pengisian coolant baru.',
            'rantai_putus' => 'Sambungan rantai aus dan terlepas dari gir belakang; dilakukan penggantian master link rantai dan penyetelan ketegangan roda.',
            default => 'Pemeriksaan menyeluruh komponen kelistrikan, pengapian, dan sistem penggerak hingga kendaraan kembali normal.',
        };
    }

    private function isTallScreenshot(string $bytes): bool
    {
        if ($bytes === '') {
            return false;
        }

        $info = @getimagesizefromstring($bytes);
        if (! is_array($info) || ($info[0] ?? 0) <= 0 || ($info[1] ?? 0) <= 0) {
            return true;
        }

        return $info[1] > ($info[0] * 1.55);
    }

    private function isScreenshotOrNyelenehImage(string $bytes, string $path, bool $hadJunkDiagnosis): bool
    {
        if ($this->isTallScreenshot($bytes)) {
            return true;
        }

        return $hadJunkDiagnosis && str_ends_with(strtolower($path), '.png');
    }

    /**
     * @return list<string>
     */
    private function sortedAssets(string $subDir): array
    {
        $files = glob(resource_path("assets/uas/{$subDir}/*.jpg")) ?: [];
        natsort($files);

        return array_values($files);
    }

    private function fontPath(bool $bold = false): ?string
    {
        $path = resource_path('assets/uas/fonts/' . ($bold ? 'sans-bold.ttf' : 'sans-regular.ttf'));

        return is_file($path) ? $path : null;
    }

    private function renderKtpJpeg(User $mitra, string $nik, ?string $portraitPath): string
    {
        $w = 900;
        $h = 560;
        $im = imagecreatetruecolor($w, $h);
        imagealphablending($im, true);

        // Latar belakang biru muda lembut khas kartu identitas simulasi
        for ($y = 0; $y < $h; $y++) {
            $t = $y / $h;
            $r = (int) round(226 + (244 - 226) * $t);
            $g = (int) round(239 + (249 - 239) * $t);
            $b = (int) round(254 + (255 - 254) * $t);
            $c = imagecolorallocate($im, $r, $g, $b);
            imageline($im, 0, $y, $w, $y, $c);
        }

        $navy = imagecolorallocate($im, 11, 27, 51);
        $teal = imagecolorallocate($im, 13, 148, 136);
        $slate = imagecolorallocate($im, 71, 85, 105);
        $white = imagecolorallocate($im, 255, 255, 255);
        $amber = imagecolorallocate($im, 251, 191, 36);
        $cardBorder = imagecolorallocate($im, 148, 163, 184);
        $photoBg = imagecolorallocate($im, 203, 213, 225);

        // Border kartu dan header atas
        imagerectangle($im, 1, 1, $w - 2, $h - 2, $cardBorder);
        imagefilledrectangle($im, 0, 0, $w, 64, $navy);
        imagefilledrectangle($im, 0, 64, $w, 69, $teal);

        $this->drawText($im, 'KARTU IDENTITAS MITRA · SIMULASI UAS', 32, 41, 17, $white, true);
        $this->drawRightText($im, 'MOGOKIN VERIFIED', $w - 32, 40, 12, $amber, true);

        $this->drawText($im, 'PROVINSI JAWA TENGAH', 32, 102, 14, $navy, true);
        $this->drawText($im, 'KOTA SEMARANG', 32, 126, 12, $slate, true);

        // Bingkai foto potret di sisi kanan
        $px = 640;
        $py = 96;
        $pw = 220;
        $ph = 270;
        imagefilledrectangle($im, $px - 4, $py - 4, $px + $pw + 4, $py + $ph + 4, $white);
        imagerectangle($im, $px - 4, $py - 4, $px + $pw + 4, $py + $ph + 4, $cardBorder);
        imagefilledrectangle($im, $px, $py, $px + $pw, $py + $ph, $photoBg);

        if ($portraitPath && is_file($portraitPath)) {
            $src = @imagecreatefromjpeg($portraitPath);
            if ($src) {
                $sw = imagesx($src);
                $sh = imagesy($src);
                // Crop aspect 220:270 dari bagian atas-tengah agar kepala tidak terpotong
                $targetRatio = $pw / $ph;
                $srcRatio = $sw / $sh;
                if ($srcRatio > $targetRatio) {
                    $cw = (int) round($sh * $targetRatio);
                    $cx = (int) floor(($sw - $cw) / 2);
                    imagecopyresampled($im, $src, $px, $py, $cx, 0, $pw, $ph, $cw, $sh);
                } else {
                    $ch = (int) round($sw / $targetRatio);
                    $cy = (int) floor(($sh - $ch) / 4);
                    imagecopyresampled($im, $src, $px, $py, 0, $cy, $pw, $ph, $sw, $ch);
                }
                imagedestroy($src);
            }
        }
        $this->drawCenteredText($im, 'Kota Semarang', $px + (int) ($pw / 2), $py + $ph + 26, 11, $slate, false);
        $this->drawCenteredText($im, '06-12-2026', $px + (int) ($pw / 2), $py + $ph + 46, 11, $navy, true);

        // Baris NIK utama
        $this->drawText($im, 'NIK', 32, 168, 13, $slate, true);
        $this->drawText($im, ': ' . $nik, 195, 169, 17, $navy, true);

        $workshopName = $mitra->workshop_name ?: ('Bengkel ' . $mitra->name);
        $address = $mitra->workshop_address ?: 'Jl. Pandanaran No. 58, Kota Semarang';
        $fields = [
            ['Nama', strtoupper($mitra->name)],
            ['Bengkel', $this->truncate($workshopName, 38)],
            ['Tempat/Tgl Lahir', 'SEMARANG, 12-08-1991'],
            ['Jenis Kelamin', 'WNI / MITRA AKTIF'],
            ['Alamat', $this->truncate($address, 43)],
            ['Pekerjaan', 'MEKANIK / PEMILIK BENGKEL'],
            ['Berlaku Hingga', 'SEUMUR HIDUP (SIMULASI UAS)'],
        ];

        $rowY = 208;
        foreach ($fields as [$label, $value]) {
            $this->drawText($im, $label, 32, $rowY, 12, $slate, false);
            $this->drawText($im, ': ' . $value, 195, $rowY, $label === 'Alamat' ? 11 : 12, $navy, true);
            $rowY += 34;
        }

        // Footer disclaimer simulasi
        imagefilledrectangle($im, 0, $h - 46, $w, $h, $navy);
        $this->drawCenteredText($im, 'DOKUMEN SIMULASI UAS MOGOKIN PBL-202601-07 · POLITEKNIK NEGERI SEMARANG', (int) ($w / 2), $h - 17, 11, $white, true);

        ob_start();
        imagejpeg($im, null, 86);
        $bytes = (string) ob_get_clean();
        imagedestroy($im);

        return $bytes;
    }

    private function renderFallbackWorkshopJpeg(User $mitra): string
    {
        $w = 800;
        $h = 533;
        $im = imagecreatetruecolor($w, $h);
        $bg = imagecolorallocate($im, 241, 245, 249);
        $navy = imagecolorallocate($im, 11, 27, 51);
        $teal = imagecolorallocate($im, 13, 148, 136);
        $white = imagecolorallocate($im, 255, 255, 255);
        imagefilledrectangle($im, 0, 0, $w, $h, $bg);
        imagefilledrectangle($im, 0, 0, $w, 96, $teal);
        $workshopName = $mitra->workshop_name ?: ('Bengkel ' . $mitra->name);
        $this->drawCenteredText($im, strtoupper($workshopName), (int) ($w / 2), 58, 20, $white, true);
        $this->drawCenteredText($im, $mitra->workshop_address ?: 'Kota Semarang, Jawa Tengah', (int) ($w / 2), 260, 15, $navy, false);
        ob_start();
        imagejpeg($im, null, 85);
        $bytes = (string) ob_get_clean();
        imagedestroy($im);

        return $bytes;
    }

    private function renderNibPng(User $mitra): string
    {
        $w = 1000;
        $h = 700;
        $im = imagecreatetruecolor($w, $h);

        $paper = imagecolorallocate($im, 252, 253, 251);
        $navy = imagecolorallocate($im, 11, 27, 51);
        $teal = imagecolorallocate($im, 13, 148, 136);
        $tealSoft = imagecolorallocate($im, 230, 246, 244);
        $slate = imagecolorallocate($im, 71, 85, 105);
        $lineColor = imagecolorallocate($im, 203, 213, 225);
        $white = imagecolorallocate($im, 255, 255, 255);
        $gold = imagecolorallocate($im, 180, 120, 20);

        imagefilledrectangle($im, 0, 0, $w, $h, $paper);

        // Bingkai ganda resmi
        imagerectangle($im, 22, 22, $w - 23, $h - 23, $navy);
        imagerectangle($im, 23, 23, $w - 24, $h - 24, $navy);
        imagerectangle($im, 32, 32, $w - 33, $h - 33, $teal);

        // Header surat NIB
        imagefilledrectangle($im, 33, 33, $w - 34, 136, $navy);
        $this->drawCenteredText($im, 'SISTEM PERIZINAN BERUSAHA TERINTEGRASI · SIMULASI UAS', (int) ($w / 2), 70, 12, $tealSoft, true);
        $this->drawCenteredText($im, 'NOMOR INDUK BERUSAHA (NIB)', (int) ($w / 2), 108, 22, $white, true);

        // Nomor NIB unik per mitra
        $nibCode = sprintf('120626000%04d', $mitra->id);
        imagefilledrectangle($im, 270, 158, 730, 206, $tealSoft);
        imagerectangle($im, 270, 158, 730, 206, $teal);
        $this->drawCenteredText($im, 'NOMOR NIB: ' . $nibCode, (int) ($w / 2), 189, 15, $navy, true);

        $workshopName = $mitra->workshop_name ?: ('Bengkel ' . $mitra->name);
        $address = $mitra->workshop_address ?: 'Jl. Pandanaran No. 58, Semarang, Jawa Tengah';
        $rows = [
            ['Nama Pelaku Usaha', $workshopName],
            ['Penanggung Jawab', $mitra->name],
            ['Nomor Telepon', $mitra->phone ?: '081200000000'],
            ['Alamat Lokasi Usaha', $this->truncate($address, 52)],
            ['Kode KBLI Utama', '45407 - Reparasi dan Perawatan Sepeda Motor'],
            ['Skala & Status Usaha', 'Usaha Mikro Kecil (UMK) · Risiko Rendah'],
            ['Tanggal Terbit', '06 Desember 2026 · Berlaku Nasional'],
        ];

        $y = 262;
        foreach ($rows as [$k, $v]) {
            $this->drawText($im, $k, 80, $y, 13, $slate, false);
            $this->drawText($im, ':  ' . $v, 330, $y, 13, $navy, true);
            imageline($im, 80, $y + 14, $w - 80, $y + 14, $lineColor);
            $y += 45;
        }

        // Segel resmi kanan bawah
        $cx = 820;
        $cy = 595;
        imageellipse($im, $cx, $cy, 124, 124, $teal);
        imageellipse($im, $cx, $cy, 114, 114, $gold);
        $this->drawCenteredText($im, 'OSS · NIB', $cx, $cy - 7, 10, $teal, true);
        $this->drawCenteredText($im, 'SIMULASI UAS', $cx, $cy + 13, 8, $navy, true);

        $this->drawText($im, 'Diterbitkan untuk keperluan verifikasi kemitraan MOGOKIN PBL-202601-07.', 80, 608, 11, $slate, false);
        $this->drawText($im, 'Dokumen simulasi akademik (Politeknik Negeri Semarang).', 80, 630, 11, $slate, true);

        ob_start();
        imagepng($im, null, 6);
        $bytes = (string) ob_get_clean();
        imagedestroy($im);

        return $bytes;
    }

    private function renderCertificatePng(User $mitra): string
    {
        $w = 1000;
        $h = 700;
        $im = imagecreatetruecolor($w, $h);

        $cream = imagecolorallocate($im, 255, 253, 248);
        $navy = imagecolorallocate($im, 11, 27, 51);
        $teal = imagecolorallocate($im, 13, 148, 136);
        $gold = imagecolorallocate($im, 217, 119, 6);
        $goldSoft = imagecolorallocate($im, 254, 243, 199);
        $slate = imagecolorallocate($im, 71, 85, 105);
        $tealSoft = imagecolorallocate($im, 230, 246, 244);

        imagefilledrectangle($im, 0, 0, $w, $h, $cream);

        // Frame sertifikat
        imagerectangle($im, 24, 24, $w - 25, $h - 25, $navy);
        imagerectangle($im, 25, 25, $w - 26, $h - 26, $navy);
        imagerectangle($im, 36, 36, $w - 37, $h - 37, $gold);
        imagerectangle($im, 37, 37, $w - 38, $h - 38, $gold);

        // Aksen sudut teal
        imagefilledrectangle($im, 24, 24, 120, 46, $teal);
        imagefilledrectangle($im, $w - 120, 24, $w - 24, 46, $teal);

        // Header lencana
        imagefilledrectangle($im, 210, 74, 790, 110, $tealSoft);
        imagerectangle($im, 210, 74, 790, 110, $teal);
        $this->drawCenteredText($im, 'LEMBAGA SERTIFIKASI MEKANIK OTOMOTIF · SIMULASI UAS', (int) ($w / 2), 98, 12, $navy, true);

        $this->drawCenteredText($im, 'SERTIFIKAT KOMPETENSI MEKANIK', (int) ($w / 2), 164, 26, $navy, true);
        imageline($im, 290, 182, 710, 182, $gold);

        $this->drawCenteredText($im, 'Diberikan secara resmi sebagai bukti kelayakan teknis kepada:', (int) ($w / 2), 226, 13, $slate, false);

        // Nama penerima
        $this->drawCenteredText($im, strtoupper($mitra->name), (int) ($w / 2), 290, 25, $teal, true);
        $workshopName = $mitra->workshop_name ?: ('Bengkel ' . $mitra->name);
        $this->drawCenteredText($im, 'Unit Bengkel Mitra: ' . $workshopName, (int) ($w / 2), 332, 14, $navy, true);

        // Kotak deskripsi kompetensi
        imagefilledrectangle($im, 120, 368, 880, 472, $tealSoft);
        imagerectangle($im, 120, 368, 880, 472, $teal);
        $this->drawCenteredText($im, 'KOMPETENSI UTAMA', (int) ($w / 2), 396, 12, $teal, true);
        $this->drawCenteredText($im, 'Perawatan, Diagnostik Kelistrikan, Injeksi & Penanganan', (int) ($w / 2), 426, 14, $navy, true);
        $this->drawCenteredText($im, 'Darurat Sepeda Motor Jalan Raya (Standar Operasional MOGOKIN)', (int) ($w / 2), 452, 13, $slate, false);

        // Footer sertifikat
        $certNo = sprintf('MGN-CERT-2026-%04d', $mitra->id);
        $this->drawText($im, 'Nomor Sertifikat : ' . $certNo, 120, 560, 12, $navy, true);
        $this->drawText($im, 'Diterbitkan di    : Kota Semarang, 06 Desember 2026', 120, 588, 12, $slate, false);
        $this->drawText($im, 'Status Kelulusan  : KOMPETEN · BERLAKU 3 TAHUN', 120, 616, 12, $teal, true);

        // Stempel emas/teal kanan bawah
        $cx = 800;
        $cy = 582;
        imagefilledellipse($im, $cx, $cy, 130, 130, $goldSoft);
        imageellipse($im, $cx, $cy, 130, 130, $gold);
        imageellipse($im, $cx, $cy, 118, 118, $teal);
        $this->drawCenteredText($im, 'KOMPETEN', $cx, $cy - 6, 10, $navy, true);
        $this->drawCenteredText($im, '2026', $cx, $cy + 16, 12, $gold, true);

        ob_start();
        imagepng($im, null, 6);
        $bytes = (string) ob_get_clean();
        imagedestroy($im);

        return $bytes;
    }

    private function drawText($im, string $text, int $x, int $y, int $sizePt, int $color, bool $bold = false): void
    {
        $font = $this->fontPath($bold);
        if ($font && function_exists('imagettftext')) {
            imagettftext($im, (float) $sizePt, 0.0, $x, $y, $color, $font, $text);

            return;
        }

        imagestring($im, $bold ? 5 : 4, $x, max(0, $y - 14), $text, $color);
    }

    private function drawCenteredText($im, string $text, int $centerX, int $y, int $sizePt, int $color, bool $bold = false): void
    {
        $font = $this->fontPath($bold);
        if ($font && function_exists('imagettftext') && function_exists('imagettfbbox')) {
            $box = imagettfbbox((float) $sizePt, 0.0, $font, $text);
            $textW = is_array($box) ? abs($box[2] - $box[0]) : 0;
            $x = (int) round($centerX - ($textW / 2));
            imagettftext($im, (float) $sizePt, 0.0, max(12, $x), $y, $color, $font, $text);

            return;
        }

        $fontId = $bold ? 5 : 4;
        $approxW = strlen($text) * imagefontwidth($fontId);
        imagestring($im, $fontId, max(12, (int) round($centerX - $approxW / 2)), max(0, $y - 14), $text, $color);
    }

    private function drawRightText($im, string $text, int $rightX, int $y, int $sizePt, int $color, bool $bold = false): void
    {
        $font = $this->fontPath($bold);
        if ($font && function_exists('imagettftext') && function_exists('imagettfbbox')) {
            $box = imagettfbbox((float) $sizePt, 0.0, $font, $text);
            $textW = is_array($box) ? abs($box[2] - $box[0]) : 0;
            imagettftext($im, (float) $sizePt, 0.0, max(12, (int) round($rightX - $textW)), $y, $color, $font, $text);

            return;
        }

        $fontId = $bold ? 5 : 4;
        $approxW = strlen($text) * imagefontwidth($fontId);
        imagestring($im, $fontId, max(12, $rightX - $approxW), max(0, $y - 14), $text, $color);
    }

    private function truncate(string $text, int $maxChars): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', $text) ?? $text);
        if (mb_strlen($clean) <= $maxChars) {
            return $clean;
        }

        return mb_substr($clean, 0, $maxChars - 3) . '...';
    }
}
