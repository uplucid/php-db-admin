<?php

namespace App\controllers;

use App\services\DB;
use App\services\ViewContext;

class ImportController
{
    public static function form(string $db): void
    {
        self::connectToDatabase($db, true);
        self::render($db);
    }

    public static function run(string $db): void
    {
        if (!self::connectToDatabase($db, false)) {
            return;
        }

        $result = null;
        $error = null;

        try {
            $file = $_FILES['sql_file'] ?? null;
            if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                throw new \RuntimeException('Please choose a SQL file to import.');
            }
            if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                throw new \RuntimeException(self::uploadErrorMessage((int)$file['error']));
            }
            if (!is_uploaded_file((string)$file['tmp_name'])) {
                throw new \RuntimeException('Invalid upload.');
            }

            $sql = file_get_contents((string)$file['tmp_name']);
            if ($sql === false || trim($sql) === '') {
                throw new \RuntimeException('The uploaded SQL file is empty.');
            }

            $pdo = DB::getPdo();
            $pdo->exec($sql);

            $result = [
                'filename' => (string)($file['name'] ?? 'SQL file'),
                'bytes' => (int)($file['size'] ?? strlen($sql)),
            ];
        } catch (\Throwable $e) {
            $pdo = null;
            try {
                $pdo = DB::getPdo();
            } catch (\Throwable) {
            }
            if ($pdo !== null && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $e->getMessage();
        }

        self::render($db, $result, $error);
    }

    private static function connectToDatabase(string $db, bool $redirectOnInvalid): bool
    {
        AuthController::reconnect();
        $driver = DB::getDriver();
        if ($driver !== 'sqlite') {
            if (!DB::validateDatabaseName($db)) {
                if ($redirectOnInvalid) {
                    \Flight::redirect('/');
                } else {
                    \Flight::json(['error' => 'Invalid database name']);
                }
                return false;
            }
            DB::useDatabase($db);
        }
        return true;
    }

    private static function render(string $db, ?array $result = null, ?string $error = null): void
    {
        \Flight::render('import.latte', array_merge(
            ViewContext::build($db, null, 'import'),
            [
                'result' => $result,
                'error' => $error,
                'maxUploadSize' => ini_get('upload_max_filesize'),
                'postMaxSize' => ini_get('post_max_size'),
            ]
        ));
    }

    private static function uploadErrorMessage(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The uploaded file is too large.',
            UPLOAD_ERR_PARTIAL => 'The uploaded file was only partially received.',
            UPLOAD_ERR_NO_TMP_DIR => 'The server is missing a temporary upload directory.',
            UPLOAD_ERR_CANT_WRITE => 'The server could not write the uploaded file.',
            UPLOAD_ERR_EXTENSION => 'A PHP extension stopped the upload.',
            default => 'Upload failed.',
        };
    }
}
