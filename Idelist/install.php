<?php

declare(strict_types=1);

use Illuminate\Database\Capsule\Manager as DB;

if (!class_exists(DB::class)) {
    throw new \RuntimeException('Database not initialized.');
}

// Tablolar çekirdek migrasyonlarıyla oluşur (idempotent: CREATE TABLE IF NOT EXISTS). Eksikse burada tamamlanır.
$pdo = DB::connection()->getPdo();
if ($pdo->query("SHOW TABLES LIKE 'ideas'")->fetchColumn() === false) {
    $dir = rtrim((string) $basePath, '/\\') . '/App/Database/migrations/';
    foreach (['2026_04_21_000001_create_idelist_tables.php', '2026_04_22_000001_idelist_dynamic_statuses.php'] as $m) {
        $def = require $dir . $m;
        ($def['up'])($pdo);
    }
}
