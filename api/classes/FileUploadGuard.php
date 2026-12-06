<?php
/**
 * Defense-in-depth file upload validator & safe filesystem helper.
 *
 * Enforces:
 * - Strict max file size (default 5 MB, aligning with User Manual policy).
 * - Magic-byte signature inspection (PDF `%PDF-`, JPEG `FF D8 FF`, PNG `89 50 4E 47`, WebP `RIFF..WEBP`).
 * - MIME-type allowlist via `finfo` when available.
 * - CSPRNG filename generation (eliminating attacker-controlled names and path traversal).
 * - Containment-checked deletion (`safeUnlink`) preventing `../` traversal.
 */
class FileUploadGuard
{
    const MAX_BYTES = 5242880; // 5 MiB

    private static $imageMagic = [
        'jpg'  => ["\xFF\xD8\xFF"],
        'jpeg' => ["\xFF\xD8\xFF"],
        'png'  => ["\x89PNG\r\n\x1A\n"],
        'webp' => ['RIFF'],
    ];

    private static $imageMimes = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    /**
     * Validate a raw byte buffer or file path for PDF magic signature & size.
     */
    public static function validatePdfBuffer($bytes, $maxBytes = self::MAX_BYTES)
    {
        if (!is_string($bytes) || strlen($bytes) < 5) {
            return ['ok' => false, 'error' => 'Uploaded file is empty or corrupted.'];
        }
        if (strlen($bytes) > $maxBytes) {
            return ['ok' => false, 'error' => 'PDF exceeds the 5 MB maximum file size limit.'];
        }
        if (strncmp($bytes, '%PDF-', 5) !== 0) {
            return ['ok' => false, 'error' => 'File signature does not match a valid PDF document.'];
        }
        return ['ok' => true, 'ext' => 'pdf', 'mime' => 'application/pdf'];
    }

    /**
     * Validate an image byte buffer by magic bytes & size.
     */
    public static function validateImageBuffer($bytes, $maxBytes = self::MAX_BYTES)
    {
        if (!is_string($bytes) || strlen($bytes) < 12) {
            return ['ok' => false, 'error' => 'Uploaded image is empty or corrupted.'];
        }
        if (strlen($bytes) > $maxBytes) {
            return ['ok' => false, 'error' => 'Image exceeds the 5 MB maximum file size limit.'];
        }
        if (strncmp($bytes, "\xFF\xD8\xFF", 3) === 0) {
            return ['ok' => true, 'ext' => 'jpg', 'mime' => 'image/jpeg'];
        }
        if (strncmp($bytes, "\x89PNG\r\n\x1A\n", 8) === 0) {
            return ['ok' => true, 'ext' => 'png', 'mime' => 'image/png'];
        }
        if (strncmp($bytes, 'RIFF', 4) === 0 && substr($bytes, 8, 4) === 'WEBP') {
            return ['ok' => true, 'ext' => 'webp', 'mime' => 'image/webp'];
        }
        return ['ok' => false, 'error' => 'Unsupported image format. Only JPEG, PNG, and WebP are permitted.'];
    }

    /**
     * Validate a PSR-7 UploadedFileInterface (from Slim 4) and store it under a CSPRNG name.
     */
    public static function validateAndStorePsr7Upload($uploadedFile, $kind, $targetDir, $maxBytes = self::MAX_BYTES)
    {
        if (!$uploadedFile || !method_exists($uploadedFile, 'getError') || $uploadedFile->getError() !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'File upload failed or was missing.'];
        }
        $size = (int) $uploadedFile->getSize();
        if ($size <= 0 || $size > $maxBytes) {
            return ['ok' => false, 'error' => 'File size must be between 1 byte and 5 MB.'];
        }

        $stream = $uploadedFile->getStream();
        $stream->rewind();
        $head = (string) $stream->read(32);
        $stream->rewind();

        if ($kind === 'pdf') {
            if (strncmp($head, '%PDF-', 5) !== 0) {
                return ['ok' => false, 'error' => 'File magic bytes do not match a valid PDF.'];
            }
            $ext = 'pdf';
        } elseif ($kind === 'image') {
            $check = self::validateImageBuffer($head, $maxBytes);
            if (!$check['ok']) {
                return $check;
            }
            $ext = $check['ext'];
        } else {
            return ['ok' => false, 'error' => 'Unsupported upload category.'];
        }

        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0750, true);
        }
        $safeName = bin2hex(random_bytes(16)) . '.' . $ext;
        $dest = rtrim($targetDir, '/\\') . DIRECTORY_SEPARATOR . $safeName;
        $uploadedFile->moveTo($dest);

        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $detectedMime = $finfo ? finfo_file($finfo, $dest) : '';
            if ($finfo) {
                finfo_close($finfo);
            }
            $allowed = $kind === 'pdf' ? ['application/pdf'] : array_keys(self::$imageMimes);
            if ($detectedMime !== '' && !in_array($detectedMime, $allowed, true)) {
                @unlink($dest);
                return ['ok' => false, 'error' => 'Detected MIME type is not permitted.'];
            }
        }

        return ['ok' => true, 'filename' => $safeName, 'path' => $dest];
    }

    /**
     * Safely delete a single filename inside an allowed base directory (blocks traversal).
     */
    public static function safeUnlink($baseDir, $filename)
    {
        if (!is_string($filename) || trim($filename) === '') {
            return false;
        }
        $baseName = basename($filename);
        if ($baseName !== $filename || strpos($baseName, '..') !== false) {
            return false;
        }
        $realBase = realpath($baseDir);
        if ($realBase === false) {
            return false;
        }
        $candidate = realpath($realBase . DIRECTORY_SEPARATOR . $baseName);
        if ($candidate === false || strpos($candidate, $realBase . DIRECTORY_SEPARATOR) !== 0) {
            return false;
        }
        return @unlink($candidate);
    }
}
