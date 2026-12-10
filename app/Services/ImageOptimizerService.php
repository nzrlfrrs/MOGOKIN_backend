<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ImageOptimizerService
{
    public const DEFAULT_MAX_DIMENSION = 1600;

    public const DEFAULT_JPEG_QUALITY = 82;

    public const DEFAULT_WEBP_QUALITY = 82;

    public const MIN_BYTES_TO_RECOMPRESS = 120 * 1024;

    /**
     * Kompres dan perkecil dimensi foto unggahan di storage lokal secara aman (native GD).
     *
     * @return array{optimized: bool, reason: string, before_bytes: int, after_bytes: int}
     */
    public function optimizeStoredImage(
        string $disk,
        string $relativePath,
        int $maxDimension = self::DEFAULT_MAX_DIMENSION,
        int $jpegQuality = self::DEFAULT_JPEG_QUALITY,
    ): array {
        if (! extension_loaded('gd')) {
            return ['optimized' => false, 'reason' => 'gd_unavailable', 'before_bytes' => 0, 'after_bytes' => 0];
        }

        $storage = Storage::disk($disk);
        if (! $storage->exists($relativePath)) {
            return ['optimized' => false, 'reason' => 'file_missing', 'before_bytes' => 0, 'after_bytes' => 0];
        }

        $absolutePath = $storage->path($relativePath);
        if (! is_file($absolutePath) || ! is_readable($absolutePath)) {
            return ['optimized' => false, 'reason' => 'unreadable', 'before_bytes' => 0, 'after_bytes' => 0];
        }

        $beforeBytes = (int) filesize($absolutePath);
        $info = @getimagesize($absolutePath);
        if (! is_array($info) || empty($info[0]) || empty($info[1]) || empty($info[2])) {
            return ['optimized' => false, 'reason' => 'not_an_image', 'before_bytes' => $beforeBytes, 'after_bytes' => $beforeBytes];
        }

        $width = (int) $info[0];
        $height = (int) $info[1];
        $imageType = (int) $info[2];

        if (! in_array($imageType, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            return ['optimized' => false, 'reason' => 'unsupported_type', 'before_bytes' => $beforeBytes, 'after_bytes' => $beforeBytes];
        }

        $needsResize = max($width, $height) > $maxDimension;
        if (! $needsResize && $beforeBytes < self::MIN_BYTES_TO_RECOMPRESS) {
            return ['optimized' => false, 'reason' => 'already_compact', 'before_bytes' => $beforeBytes, 'after_bytes' => $beforeBytes];
        }

        // Hindari OOM pada worker 192 MB: batasi gambar decompressed maks 20 megapiksel (~80 MB RGBA)
        if ($width * $height > 20_000_000) {
            return ['optimized' => false, 'reason' => 'pixel_limit_exceeded', 'before_bytes' => $beforeBytes, 'after_bytes' => $beforeBytes];
        }

        $source = match ($imageType) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($absolutePath),
            IMAGETYPE_PNG => @imagecreatefrompng($absolutePath),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($absolutePath) : false,
            default => false,
        };

        if (! $source instanceof \GdImage) {
            return ['optimized' => false, 'reason' => 'decode_failed', 'before_bytes' => $beforeBytes, 'after_bytes' => $beforeBytes];
        }

        $working = $source;
        $source = null;
        $exifRotated = false;

        try {
            if ($imageType === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
                $exif = @exif_read_data($absolutePath);
                $orientation = (int) ($exif['Orientation'] ?? 1);
                $angle = match ($orientation) {
                    3 => 180,
                    6 => -90,
                    8 => 90,
                    default => 0,
                };
                if ($angle !== 0) {
                    $rotated = @imagerotate($working, $angle, 0);
                    if ($rotated instanceof \GdImage) {
                        imagedestroy($working);
                        $working = $rotated;
                        $width = imagesx($working);
                        $height = imagesy($working);
                        $exifRotated = true;
                        $needsResize = max($width, $height) > $maxDimension;
                    }
                }
            }

            if ($needsResize) {
                $scale = $maxDimension / max($width, $height);
                $targetW = max(1, (int) round($width * $scale));
                $targetH = max(1, (int) round($height * $scale));

                $resized = imagecreatetruecolor($targetW, $targetH);
                if (! $resized instanceof \GdImage) {
                    return ['optimized' => false, 'reason' => 'alloc_failed', 'before_bytes' => $beforeBytes, 'after_bytes' => $beforeBytes];
                }

                if ($imageType === IMAGETYPE_PNG || $imageType === IMAGETYPE_WEBP) {
                    imagealphablending($resized, false);
                    imagesavealpha($resized, true);
                    $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);
                    imagefilledrectangle($resized, 0, 0, $targetW, $targetH, $transparent);
                }

                imagecopyresampled($resized, $working, 0, 0, 0, 0, $targetW, $targetH, $width, $height);
                imagedestroy($working);
                $working = $resized;
            } elseif ($imageType === IMAGETYPE_PNG || $imageType === IMAGETYPE_WEBP) {
                imagealphablending($working, false);
                imagesavealpha($working, true);
            }

            $tempPath = $absolutePath . '.opt.' . bin2hex(random_bytes(4));
            $written = match ($imageType) {
                IMAGETYPE_JPEG => @imagejpeg($working, $tempPath, max(50, min(95, $jpegQuality))),
                IMAGETYPE_PNG => @imagepng($working, $tempPath, 7),
                IMAGETYPE_WEBP => function_exists('imagewebp') ? @imagewebp($working, $tempPath, self::DEFAULT_WEBP_QUALITY) : false,
                default => false,
            };

            if (! $written || ! is_file($tempPath)) {
                @unlink($tempPath);

                return ['optimized' => false, 'reason' => 'encode_failed', 'before_bytes' => $beforeBytes, 'after_bytes' => $beforeBytes];
            }

            $afterBytes = (int) filesize($tempPath);
            if (! $needsResize && ! $exifRotated && $afterBytes >= $beforeBytes) {
                @unlink($tempPath);

                return ['optimized' => false, 'reason' => 'not_smaller', 'before_bytes' => $beforeBytes, 'after_bytes' => $beforeBytes];
            }

            if (! @rename($tempPath, $absolutePath)) {
                @unlink($tempPath);

                return ['optimized' => false, 'reason' => 'replace_failed', 'before_bytes' => $beforeBytes, 'after_bytes' => $beforeBytes];
            }

            return [
                'optimized' => true,
                'reason' => $needsResize ? 'resized_and_compressed' : 'compressed',
                'before_bytes' => $beforeBytes,
                'after_bytes' => $afterBytes,
            ];
        } catch (\Throwable $e) {
            Log::warning("Gagal mengoptimasi foto [{$relativePath}]: " . $e->getMessage());

            return ['optimized' => false, 'reason' => 'exception', 'before_bytes' => $beforeBytes, 'after_bytes' => $beforeBytes];
        } finally {
            if ($working instanceof \GdImage) {
                imagedestroy($working);
            }
        }
    }
}
