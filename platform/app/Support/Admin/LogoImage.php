<?php

namespace App\Support\Admin;

/**
 * D-143: a bar's logo. Whatever arrives is read as a PNG, JPEG or WebP picture and drawn again as a small PNG, so only
 * pixels are kept: no script, no metadata, no other file format (SVG is refused).
 */
final class LogoImage
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    /** Longest side of the kept picture: sharp at the printed size. */
    public const SIDE = 480;

    /** A small file can unpack to a huge picture: checked before it is unpacked. */
    private const MAX_SIDE = 4000;

    /** @return string|null base64 of the PNG; null when it is not such a picture */
    public static function fromDataUri(string $uri): ?string
    {
        if (! preg_match('~^data:image/(?:png|jpeg|webp);base64,~', $uri, $m) || strlen($uri) > self::MAX_BYTES * 1.4) {
            return null;
        }
        $bytes = base64_decode(substr($uri, strlen($m[0])), true);
        $size = is_string($bytes) && $bytes !== '' && strlen($bytes) <= self::MAX_BYTES ? @getimagesizefromstring($bytes) : false;
        if (! is_array($size) || ! in_array($size[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)
            || min($size[0], $size[1]) < 1 || max($size[0], $size[1]) > self::MAX_SIDE) {
            return null;
        }
        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            return null;
        }
        $scale = min(1, self::SIDE / max($size[0], $size[1]));
        [$width, $height] = [max(1, (int) round($size[0] * $scale)), max(1, (int) round($size[1] * $scale))];
        $logo = imagecreatetruecolor($width, $height);
        imagealphablending($logo, false);
        imagesavealpha($logo, true);
        imagefill($logo, 0, 0, imagecolorallocatealpha($logo, 255, 255, 255, 127));
        imagecopyresampled($logo, $source, 0, 0, 0, 0, $width, $height, $size[0], $size[1]);
        ob_start();
        imagepng($logo, null, 9);

        return base64_encode((string) ob_get_clean());
    }
}
