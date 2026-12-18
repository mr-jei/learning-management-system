<?php

/** Saves uploaded files under random names in /uploads, which the web server does not serve directly. */
class FileStore {
    public const EXTENSIONS = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'txt', 'zip', 'jpg', 'jpeg', 'png'];
    private const APP_LIMIT = 25 * 1024 * 1024;

    public static function directory(): string {
        return __DIR__ . '/uploads';
    }

    /** The smallest of our own limit and PHP's limits, in bytes. */
    public static function maxBytes(): int {
        $limits = [self::APP_LIMIT];
        foreach (['upload_max_filesize', 'post_max_size'] as $key) {
            $value = trim((string) ini_get($key));
            $bytes = (int) $value;
            $bytes *= match (strtoupper(substr($value, -1))) {
                'G' => 1024 ** 3, 'M' => 1024 ** 2, 'K' => 1024, default => 1,
            };
            if ($bytes > 0) $limits[] = $bytes;
        }
        return min($limits);
    }

    /** @return array{name: string, stored: string}|null  null when no file was chosen */
    public static function save(?array $file): ?array {
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        $tooBig = "That file is too large. The limit is " . floor(self::maxBytes() / 1048576) . " MB.";
        if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new InvalidArgumentException($tooBig);
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException("The upload did not finish. Please try again.");
        }
        if ($file['size'] > self::maxBytes()) {
            throw new InvalidArgumentException($tooBig);
        }

        $name = basename(str_replace('\\', '/', $file['name']));
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($extension, self::EXTENSIONS, true)) {
            throw new InvalidArgumentException("Allowed file types: " . implode(', ', self::EXTENSIONS) . ".");
        }
        if (mb_strlen($name) > 200) {
            $name = mb_substr($name, 0, 190) . '.' . $extension;
        }

        $dir = self::directory();
        if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
            throw new RuntimeException("Cannot create the uploads folder.");
        }
        if (!is_file("$dir/.htaccess")) {
            file_put_contents("$dir/.htaccess", "Require all denied\n");
        }

        $stored = bin2hex(random_bytes(16)) . '.' . $extension;
        if (!move_uploaded_file($file['tmp_name'], "$dir/$stored")) {
            throw new RuntimeException("Cannot write to the uploads folder.");
        }
        return ['name' => $name, 'stored' => $stored];
    }

    public static function remove(array $storedNames): void {
        foreach (array_filter($storedNames) as $stored) {
            $path = self::directory() . '/' . basename($stored);
            if (is_file($path)) unlink($path);
        }
    }
}
