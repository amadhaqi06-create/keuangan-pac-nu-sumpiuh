<?php
declare(strict_types=1);

/**
 * Koneksi Database PDO (Singleton)
 */

require_once __DIR__ . '/config.php';

function get_db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        $pdo->exec("SET time_zone = '+07:00'");
        return $pdo;
    } catch (PDOException $e) {
        error_log('[DB Error] ' . $e->getMessage());
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, 'Koneksi database gagal: ' . $e->getMessage() . PHP_EOL);
            exit(1);
        }
        http_response_code(503);
        ?>
        <!DOCTYPE html>
        <html lang="id">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Koneksi Database Bermasalah</title>
            <style>
                body { font-family: 'Segoe UI', system-ui, sans-serif; background: #f4f7f5; color: #1b2e24; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; padding: 20px; }
                .box { background: #fff; border: 1px solid #d7e4dc; border-top: 5px solid #0d5c34; border-radius: 12px; max-width: 540px; padding: 28px 32px; box-shadow: 0 10px 30px rgba(13,92,52,.08); }
                h1 { margin: 0 0 10px; font-size: 20px; color: #0d5c34; }
                p { line-height: 1.6; font-size: 14px; color: #405549; margin: 8px 0; }
                code { background: #eaf5ef; color: #0d5c34; padding: 2px 6px; border-radius: 4px; font-size: 13px; }
            </style>
        </head>
        <body>
            <div class="box">
                <h1>Koneksi Database Gagal</h1>
                <p>Sistem belum dapat terhubung ke database MySQL <code><?= htmlspecialchars(DB_NAME, ENT_QUOTES, 'UTF-8') ?></code>.</p>
                <p>Pastikan layanan <strong>MySQL</strong> di XAMPP Control Panel sudah berjalan, dan file <code>database.sql</code> sudah diimpor melalui phpMyAdmin.</p>
                <p>Pengaturan koneksi dapat disesuaikan di file <code>config/config.php</code>.</p>
                <?php if (APP_DEBUG): ?>
                    <p><strong>Detail:</strong> <?= htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>
            </div>
        </body>
        </html>
        <?php
        exit;
    }
}
