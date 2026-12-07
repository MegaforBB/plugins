<?php

declare(strict_types=1);

use Illuminate\Database\Capsule\Manager as DB;

if (!class_exists(DB::class)) {
    throw new \RuntimeException('Database not initialized.');
}

// Tablolar/ayarlar çekirdek migrasyonlarıyla oluşur (idempotent). Eksikse burada tamamlanır.
$pdo = DB::connection()->getPdo();
$root = rtrim((string) $basePath, '/\\');
if ($pdo->query("SHOW TABLES LIKE 'seo_forum_meta'")->fetchColumn() === false) {
    foreach (['2026_10_06_000001_seo_tables.php', '2026_10_06_000002_seo_permissions_settings.php', '2026_10_06_000003_seo_seed_from_core.php'] as $m) {
        $def = require $root . '/App/Database/migrations/' . $m;
        ($def['up'])($pdo);
    }
}
@mkdir($root . '/Content/storage/cache/seopro', 0775, true);
