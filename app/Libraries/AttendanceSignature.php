<?php

namespace App\Libraries;

use InvalidArgumentException;

/** Validates drawn signature images; no uploaded SVG or client-controlled paths. */
class AttendanceSignature
{
    public const MAX_BYTES = 163840;

    public static function png(mixed $value): string
    {
        if (! is_string($value) || ! str_starts_with($value, 'data:image/png;base64,') || strlen($value) > 225000) {
            throw new InvalidArgumentException('Bubuhkan tanda tangan pada kotak yang tersedia.');
        }
        $bytes = base64_decode(substr($value, 22), true);
        if ($bytes === false || strlen($bytes) > self::MAX_BYTES || ! str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
            throw new InvalidArgumentException('Gambar tanda tangan tidak valid atau terlalu besar.');
        }
        $size = @getimagesizefromstring($bytes);
        if ($size === false || $size[2] !== IMAGETYPE_PNG || $size[0] < 120 || $size[1] < 60 || $size[0] > 1024 || $size[1] > 512) {
            throw new InvalidArgumentException('Ukuran gambar tanda tangan tidak valid.');
        }
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw new InvalidArgumentException('Gambar tanda tangan tidak dapat dibaca.');
        }
        try {
            // Require visible ink, not an empty/transparent canvas or a single tap.
            $ink = 0;
            for ($y = 0; $y < $size[1] && $ink < 40; $y++) {
                for ($x = 0; $x < $size[0] && $ink < 40; $x++) {
                    $pixel = imagecolorsforindex($image, imagecolorat($image, $x, $y));
                    if ($pixel['alpha'] < 64 && $pixel['red'] + $pixel['green'] + $pixel['blue'] < 450) {
                        $ink++;
                    }
                }
            }
            if ($ink < 40) {
                throw new InvalidArgumentException('Tanda tangan masih kosong. Gambarkan tanda tangan terlebih dahulu.');
            }
            ob_start();
            imagepng($image);
            $normalized = ob_get_clean();
            if (! is_string($normalized) || strlen($normalized) > self::MAX_BYTES) {
                throw new InvalidArgumentException('Gambar tanda tangan terlalu besar.');
            }
            return $normalized;
        } finally {
            imagedestroy($image);
        }
    }
}
