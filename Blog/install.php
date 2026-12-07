<?php

declare(strict_types=1);

use Illuminate\Database\Capsule\Manager as DB;

if (!class_exists(DB::class)) {
    throw new \RuntimeException('Database not initialized.');
}

// Tablolar çekirdek migrasyonuyla oluşur (idempotent). Eksikse burada tamamlanır.
$pdo = DB::connection()->getPdo();
if ($pdo->query("SHOW TABLES LIKE 'blog_posts'")->fetchColumn() === false) {
    $def = require rtrim((string) $basePath, '/\\') . '/App/Database/migrations/2026_10_09_000001_blog_tables.php';
    ($def['up'])($pdo);
}
