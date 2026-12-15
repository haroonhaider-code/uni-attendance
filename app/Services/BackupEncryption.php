<?php

namespace App\Services;

/**
 * Backup file encryption at rest (2026-12-05).
 *
 * backup:database encrypts the finished backup file with AES-256-CBC
 * (openssl) and backup:restore detects + decrypts it. The key comes
 * from BACKUP_ENCRYPTION_KEY in .env - a dedicated backup key, NOT
 * APP_KEY, so rotating APP_KEY (sessions/cookies) never kills old
 * backups, and a leaked APP_KEY alone does not open the backups.
 *
 * Key format: `base64:<44 base64 chars>` (32 random bytes), generated
 * with: php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"
 * A bare 44-char base64 value (no prefix) is accepted too.
 *
 * Encrypted file format: 12-byte magic `UNI-BKP-ENC1`, then the
 * 16-byte random IV, then the raw ciphertext. The magic is what
 * backup:restore uses to detect an encrypted backup - a plaintext
 * backup (old backups, or backups taken while the key was unset)
 * has no magic and restores exactly as before.
 *
 * WARNING: losing BACKUP_ENCRYPTION_KEY means encrypted backups can
 * NEVER be restored. Keep the key with the off-server .env copy
 * (see DEPLOY.md §4). The key is never written to any file by this
 * class and never appears in logs or output.
 */
class BackupEncryption
{
    /** Magic header of every encrypted backup file (12 bytes). */
    public const MAGIC = 'UNI-BKP-ENC1';

    public const CIPHER = 'AES-256-CBC';

    /**
     * The configured 32-byte key, or null when BACKUP_ENCRYPTION_KEY
     * is unset / malformed. A malformed key is treated as unset
     * (plaintext + warning) rather than failing the backup - a
     * backup must never be lost because of a typo in the key.
     */
    public static function key(): ?string
    {
        $raw = trim((string) config('app.backup_encryption_key', ''));
        if ($raw === '') {
            return null;
        }
        if (str_starts_with($raw, 'base64:')) {
            $raw = substr($raw, 7);
        }
        $decoded = base64_decode($raw, true);
        if ($decoded === false || strlen($decoded) !== 32) {
            return null;
        }

        return $decoded;
    }

    public static function enabled(): bool
    {
        return self::key() !== null;
    }

    /** True when the file starts with the encrypted-backup magic. */
    public static function isEncrypted(string $path): bool
    {
        $head = @file_get_contents($path, false, null, 0, strlen(self::MAGIC));

        return $head === self::MAGIC;
    }

    /**
     * Encrypt $path into $path.'.enc' (plaintext file untouched -
     * the caller deletes it after a successful encrypt). Returns
     * the new path. Throws on any failure; no partial .enc file
     * is left behind.
     */
    public static function encryptFile(string $path): string
    {
        $key = self::key();
        if ($key === null) {
            throw new \RuntimeException('BACKUP_ENCRYPTION_KEY is not set (or is not 32 bytes) - cannot encrypt.');
        }
        $plain = @file_get_contents($path);
        if ($plain === false) {
            throw new \RuntimeException('Could not read backup file for encryption: '.$path);
        }
        $iv = random_bytes(16);
        $cipher = openssl_encrypt($plain, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv);
        if ($cipher === false) {
            throw new \RuntimeException('openssl encryption failed.');
        }
        $dest = $path.'.enc';
        // Integration review (2026-12-15): disk full par partial write
        // bytes count deta hai, false nahi - poori length check karo,
        // warna truncated .enc success samjha jata aur plaintext
        // delete ho jata.
        $payload = self::MAGIC.$iv.$cipher;
        if (@file_put_contents($dest, $payload) !== strlen($payload)) {
            @unlink($dest);
            throw new \RuntimeException('Could not write encrypted backup file: '.$dest);
        }

        return $dest;
    }

    /**
     * Decrypt an encrypted backup into $destPath (must not exist
     * yet, or is overwritten). Throws when the file is not
     * encrypted, the key is missing/wrong, or the data is corrupt.
     * A wrong key and a corrupt file both fail here - never silently
     * produce a bad plaintext file for the restore to run on.
     */
    public static function decryptFile(string $path, string $destPath): void
    {
        $key = self::key();
        if ($key === null) {
            throw new \RuntimeException('BACKUP_ENCRYPTION_KEY is not set (or is not 32 bytes) - an encrypted backup cannot be decrypted without it.');
        }
        $data = @file_get_contents($path);
        if ($data === false) {
            throw new \RuntimeException('Could not read encrypted backup file: '.$path);
        }
        if (substr($data, 0, strlen(self::MAGIC)) !== self::MAGIC) {
            throw new \RuntimeException('File does not start with the encrypted-backup header - not an encrypted backup.');
        }
        $iv = substr($data, strlen(self::MAGIC), 16);
        $cipher = substr($data, strlen(self::MAGIC) + 16);
        if ($iv === false || $cipher === false || strlen($iv) !== 16 || $cipher === '') {
            throw new \RuntimeException('Encrypted backup is truncated or corrupt.');
        }
        $plain = openssl_decrypt($cipher, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv);
        if ($plain === false) {
            throw new \RuntimeException('Decryption failed - wrong BACKUP_ENCRYPTION_KEY or corrupt backup file.');
        }
        if (@file_put_contents($destPath, $plain) !== strlen($plain)) {
            @unlink($destPath);
            throw new \RuntimeException('Could not write decrypted backup file: '.$destPath);
        }
    }
}
