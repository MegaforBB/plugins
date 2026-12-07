<?php

declare(strict_types=1);

use Illuminate\Database\Capsule\Manager as DB;

if (!class_exists(DB::class)) {
    throw new \RuntimeException('Database not initialized.');
}

// Tablolar çekirdek migrasyonlarıyla oluşur (idempotent). Eksikse burada tamamlanır.
$pdo = DB::connection()->getPdo();
$root = rtrim((string) $basePath, '/\\');
if ($pdo->query("SHOW TABLES LIKE 'showcase_items'")->fetchColumn() === false) {
    foreach (['2026_10_05_000001_showcase_tables.php', '2026_10_05_000002_showcase_permissions.php'] as $m) {
        $def = require $root . '/App/Database/migrations/' . $m;
        ($def['up'])($pdo);
    }
}

// İndirme dosyaları web kökü dışında, herkese kapalı dizinde tutulur (uploads/ herkese açıktır).
$dir = $root . '/Content/storage/showcase/files';
if (!is_dir($dir)) {
    @mkdir($dir, 0775, true);
}
@file_put_contents(dirname($dir) . '/.htaccess', "Require all denied\nDeny from all\n");
@file_put_contents($dir . '/index.html', '');
