<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PrivateAttachmentResponse
{
    private const ALLOWED_DISK = 'local';
    private const ALLOWED_PREFIX = 'submissions/';

    /**
     * Unduh lampiran dari storage privat dengan validasi ketat untuk mencegah
     * path traversal, disk tampering, dan kebocoran path internal.
     */
    public static function download(?array $attachments, int $index): StreamedResponse
    {
        if (!is_array($attachments) || $index < 0 || !array_key_exists($index, $attachments)) {
            abort(404, 'Lampiran tidak ditemukan.');
        }

        $attachment = $attachments[$index];
        if (!is_array($attachment)) {
            abort(404, 'Metadata lampiran tidak valid.');
        }

        $disk = $attachment['disk'] ?? self::ALLOWED_DISK;
        if ($disk !== self::ALLOWED_DISK) {
            abort(403, 'Akses penyimpanan lampiran tidak diizinkan.');
        }

        $rawPath = $attachment['path'] ?? null;
        if (!is_string($rawPath) || !self::isSafeRelativePath($rawPath)) {
            abort(404, 'Lampiran tidak ditemukan.');
        }

        $storage = Storage::disk(self::ALLOWED_DISK);
        if (!$storage->exists($rawPath)) {
            abort(404, 'Berkas fisik tidak ditemukan.');
        }

        $rootReal = realpath($storage->path(''));
        $fileReal = realpath($storage->path($rawPath));
        if ($rootReal === false || $fileReal === false) {
            abort(404, 'Berkas fisik tidak ditemukan.');
        }

        $normalizedRoot = rtrim(str_replace('\\', '/', $rootReal), '/') . '/';
        $normalizedFile = str_replace('\\', '/', $fileReal);
        if (!str_starts_with($normalizedFile, $normalizedRoot)) {
            abort(403, 'Akses berkas di luar direktori privat ditolak.');
        }

        $downloadName = self::sanitizeFilename($attachment['name'] ?? null, $rawPath);

        return $storage->download($rawPath, $downloadName, [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private static function isSafeRelativePath(string $path): bool
    {
        if ($path === '' || str_contains($path, "\0")) {
            return false;
        }

        // Tolak backslash, leading slash, maupun Windows drive prefix (mis. C:\)
        if (str_contains($path, '\\') || str_starts_with($path, '/') || preg_match('/^[a-zA-Z]:/', $path)) {
            return false;
        }

        // Tolak segment path traversal
        $segments = explode('/', $path);
        foreach ($segments as $segment) {
            if ($segment === '..' || $segment === '.' || $segment === '') {
                return false;
            }
        }

        return str_starts_with($path, self::ALLOWED_PREFIX);
    }

    private static function sanitizeFilename(?string $originalName, string $fallbackPath): string
    {
        $base = basename($originalName ?: $fallbackPath);
        $clean = preg_replace('/[\r\n"\\\\\/<>:|?*\x00-\x1F]+/', '_', $base);
        $clean = trim((string) $clean, " .");

        return $clean !== '' ? $clean : 'lampiran';
    }
}
