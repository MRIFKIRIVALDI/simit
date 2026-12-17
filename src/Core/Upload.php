<?php
namespace Simit\Core;

use RuntimeException;

final class Upload
{
    /**
     * Store a task attachment outside the public document root.
     * Returns null when no file was submitted.
     *
     * @param array<string,mixed> $file
     * @return array{original_name:string,stored_name:string,mime_type:string,size_bytes:int,path:string}|null
     */
    public static function taskAttachment(array $file): ?array
    {
        return self::storePrivate($file, 'uploads', false);
    }

    /** A request letter is mandatory and stored outside the public document root. */
    public static function loanLetter(array $file): array
    {
        return self::storePrivate($file, 'loan-letters', true);
    }

    private static function storePrivate(array $file, string $folder, bool $required): ?array
    {
        if (!isset($file['error']) || (int) $file['error'] === UPLOAD_ERR_NO_FILE) {
            if ($required) throw new RuntimeException('Surat permohonan wajib dilampirkan.');
            return null;
        }
        if ((int) $file['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Upload lampiran gagal.');

        $size = (int) ($file['size'] ?? 0);
        if ($size < 1 || $size > 10485760) throw new RuntimeException('Ukuran lampiran maksimal 10 MB.');
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) throw new RuntimeException('Lampiran tidak valid.');

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '';
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];
        if (!isset($allowed[$mime])) throw new RuntimeException('Format lampiran harus JPG, PNG, atau PDF.');
        if (str_starts_with($mime, 'image/') && @getimagesize($tmp) === false) {
            throw new RuntimeException('File gambar tidak valid.');
        }

        $directory = BASE_PATH . '/storage/' . $folder;
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('Folder upload tidak dapat dibuat.');
        }
        if (!is_writable($directory)) throw new RuntimeException('Folder upload tidak dapat ditulis.');

        $stored = bin2hex(random_bytes(20)) . '.' . $allowed[$mime];
        $path = $directory . '/' . $stored;
        if (!move_uploaded_file($tmp, $path)) throw new RuntimeException('Lampiran gagal disimpan.');

        return [
            'original_name' => basename((string) ($file['name'] ?? 'lampiran')),
            'stored_name' => $stored,
            'mime_type' => $mime,
            'size_bytes' => $size,
            'path' => $path,
        ];
    }

    public static function remove(?string $path): void
    {
        if ($path !== null && is_file($path)) @unlink($path);
    }
}
