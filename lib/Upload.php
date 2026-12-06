<?php
declare(strict_types=1);

/**
 * Secure image uploads.
 *   - checks PHP upload error codes and is_uploaded_file()
 *   - size limit from config (3 MB)
 *   - MIME detected from content with finfo (never trusts the client type/extension)
 *   - getimagesize() must succeed; dimension limits
 *   - random file name, fixed extension from the detected type
 *   - stored under assets/uploads/<dir>/ where .htaccess disables script execution
 */
final class Upload
{
    private const TYPES = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    /** @throws AppException */
    public static function image(array $file, string $dir): string
    {
        if (!preg_match('/^[a-z0-9_-]+$/', $dir)) {
            throw new AppException('Invalid upload destination.', 500);
        }
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) {
            throw new AppException('Please choose an image to upload.');
        }
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new AppException('The image is too large. The limit is 3 MB.');
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new AppException('The upload failed. Please try again.');
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || (PHP_SAPI !== 'cli' && !is_uploaded_file($tmp))) {
            throw new AppException('Invalid upload.');
        }
        $max = (int) app_config('security', 'upload_max_bytes');
        $size = (int) filesize($tmp);
        if ($size <= 0 || $size > $max) {
            throw new AppException('The image is too large. The limit is 3 MB.');
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if (!isset(self::TYPES[$mime])) {
            throw new AppException('Only JPEG, PNG or WebP images are accepted.');
        }
        $info = @getimagesize($tmp);
        if ($info === false || $info[0] < 200 || $info[1] < 150 || $info[0] > 8000 || $info[1] > 8000) {
            throw new AppException('The file is not a valid image (minimum 200×150, maximum 8000×8000 pixels).');
        }

        $relDir = 'assets/uploads/' . $dir;
        $absDir = APP_ROOT . '/' . $relDir;
        if (!is_dir($absDir) && !mkdir($absDir, 0755, true) && !is_dir($absDir)) {
            throw new RuntimeException('Upload directory could not be created.');
        }
        $name = bin2hex(random_bytes(16)) . '.' . self::TYPES[$mime];
        $target = $absDir . '/' . $name;

        $moved = PHP_SAPI === 'cli' ? copy($tmp, $target) : move_uploaded_file($tmp, $target);
        if (!$moved) {
            throw new RuntimeException('Could not store the uploaded file.');
        }
        @chmod($target, 0644);
        return $relDir . '/' . $name;
    }

    /** Deletes a file only if it lives inside assets/uploads (never seed images). */
    public static function deleteIfUploaded(string $relativePath): void
    {
        if (!preg_match('#^assets/uploads/[a-z0-9_-]+/[a-f0-9]{32}\.(jpg|png|webp)$#', $relativePath)) {
            return;
        }
        $abs = APP_ROOT . '/' . $relativePath;
        if (is_file($abs)) {
            @unlink($abs);
        }
    }
}
