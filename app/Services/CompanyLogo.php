<?php

declare(strict_types=1);

namespace App\Services;

/**
 * The company logo printed on statements and invoices (uploaded in Settings, v1.23.0).
 *
 * Kept in storage/branding (outside the web root, so a "git pull" or a clean checkout never removes it) and served only to signed-in
 * users through /company-logo. Only PNG and JPEG are accepted (never SVG: it can carry script). The file is checked by what it
 * really is, not by its name, and re-drawn with GD when available so that nothing hidden in it is kept.
 */
final class CompanyLogo
{
    public const MAX_BYTES = 1048576;   // 1 MB
    public const MAX_SIDE = 2500;       // pixels
    public const MIN_SIDE = 16;

    private const TYPES = ['image/png' => 'png', 'image/jpeg' => 'jpg'];

    public static function directory(): string
    {
        return BASE_PATH . '/storage/branding';
    }

    /** The stored file's path, or null. */
    public static function path(): ?string
    {
        foreach (['png', 'jpg'] as $ext) {
            $file = self::directory() . '/logo.' . $ext;
            if (is_file($file)) {
                return $file;
            }
        }
        return null;
    }

    public static function mime(string $file): string
    {
        return str_ends_with($file, '.jpg') ? 'image/jpeg' : 'image/png';
    }

    /**
     * @param array{name:string,tmp_name:string,size:int,error:int,type:string}|null $file one entry of $_FILES
     * @return array{ok:bool,error?:string}
     */
    public static function store(?array $file): array
    {
        if ($file === null || $file['error'] === UPLOAD_ERR_NO_FILE) {
            return ['ok' => false, 'error' => 'Choose a PNG or JPG file to upload.'];
        }
        if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE || $file['size'] > self::MAX_BYTES) {
            return ['ok' => false, 'error' => 'The logo must be smaller than 1 MB.'];
        }
        if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] <= 0 || !is_file($file['tmp_name'])) {
            return ['ok' => false, 'error' => 'The upload failed. Please try again.'];
        }

        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!isset(self::TYPES[$mime])) {
            return ['ok' => false, 'error' => 'Only a PNG or JPG picture can be used as the logo.'];
        }
        $info = @getimagesize($file['tmp_name']);
        if ($info === false || (int) $info[0] < self::MIN_SIDE || (int) $info[1] < self::MIN_SIDE) {
            return ['ok' => false, 'error' => 'That picture is too small or is not a valid image.'];
        }
        if ((int) $info[0] > self::MAX_SIDE || (int) $info[1] > self::MAX_SIDE) {
            return ['ok' => false, 'error' => 'The logo may be at most ' . self::MAX_SIDE . ' pixels wide or high. Please use a smaller picture.'];
        }

        $directory = self::directory();
        if (!is_dir($directory) && !@mkdir($directory, 0750, true) && !is_dir($directory)) {
            return ['ok' => false, 'error' => 'The server cannot store the logo right now.'];
        }

        $bytes = self::redraw($file['tmp_name'], $mime);
        if ($bytes === null) {
            // No GD: keep the file as uploaded (its type and size are already verified).
            $bytes = (string) file_get_contents($file['tmp_name']);
            $ext = self::TYPES[$mime];
        } else {
            $ext = 'png';
        }

        self::remove();
        $target = $directory . '/logo.' . $ext;
        if (@file_put_contents($target, $bytes, LOCK_EX) === false) {
            return ['ok' => false, 'error' => 'The logo could not be saved.'];
        }
        @chmod($target, 0640);

        AuditService::record('logo_updated', 'settings', null, [], ['logo' => $ext]);
        return ['ok' => true];
    }

    public static function remove(): bool
    {
        $removed = false;
        foreach (['png', 'jpg'] as $ext) {
            $file = self::directory() . '/logo.' . $ext;
            if (is_file($file) && @unlink($file)) {
                $removed = true;
            }
        }
        return $removed;
    }

    /** The logo as a clean PNG (metadata and anything appended are dropped), or null when GD is not available. */
    private static function redraw(string $file, string $mime): ?string
    {
        if (!function_exists('imagecreatefromstring') || !function_exists('imagepng')) {
            return null;
        }
        $image = @imagecreatefromstring((string) file_get_contents($file));
        if ($image === false) {
            return null;
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);
        ob_start();
        $ok = imagepng($image, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($image);
        return $ok && $png !== '' ? $png : null;
    }
}
