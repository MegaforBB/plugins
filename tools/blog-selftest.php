<?php

/**
 * Blog öz-testi (CLI). Migrasyonu 2 kez çalıştırır (idempotent mi?), saf yardımcıları ve görünürlük kurallarını bir transaction
 * içinde dener ve GERİ ALIR (veri kalmaz).
 *
 *   php -d extension=pdo_mysql -d extension=mbstring -d extension=openssl -d extension=curl -d extension=fileinfo tools/blog-selftest.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

$basePath = dirname(__DIR__);
define('MEGAFORBB_BASE_PATH', $basePath);
require $basePath . '/Forecor/Core/env.php';
require $basePath . '/Library/vendor/autoload.php';
foreach (['/Forecor/symmod/symfony.php', '/Forecor/Core/config.php', '/Forecor/laramod/laravel.php'] as $f) {
    if (is_file($basePath . $f)) {
        require $basePath . $f;
    }
}

use Illuminate\Database\Capsule\Manager as DB;
use Plugins\Blog\Models\Post;
use Plugins\Blog\Services\BlogService;

$fail = 0;
$t = static function (string $name, bool $ok) use (&$fail): void {
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    $fail += $ok ? 0 : 1;
};

$pdo = DB::connection()->getPdo();
$mig = require $basePath . '/App/Database/migrations/2026_10_09_000001_blog_tables.php';
($mig['up'])($pdo);
($mig['up'])($pdo);
$t('migrasyon iki kez çalışır', $pdo->query("SHOW TABLES LIKE 'blog_posts'")->fetchColumn() !== false);
$t('izinler tanımlı', (int) $pdo->query("SELECT COUNT(*) FROM permission_definitions WHERE `key` LIKE 'blog.%'")->fetchColumn() === 6);

// Saf yardımcılar
$t('ayrılmış sözcük slug olamaz', BlogService::uniqueSlug('Yaz') !== 'yaz');
$t('etiketler tekilleşir ve kırpılır', BlogService::parseTags('php, PHP, #Rehber ,a, ' . str_repeat('x', 50)) === ['php', 'Rehber']);
$t('en çok 8 etiket', count(BlogService::parseTags('a1,b2,c3,d4,e5,f6,g7,h8,i9,j10')) === 8);
[$html, $toc] = BlogService::withToc('<h2>Giriş</h2><p>x</p><h3>Alt</h3><h2>Giriş</h2>');
$t('içindekiler: 3 başlık, kimlikler tekil', count($toc) === 3 && $toc[0]['id'] !== $toc[2]['id'] && str_contains($html, 'id="' . $toc[1]['id'] . '"'));
$t('başlıksız metinde içindekiler yok', BlogService::withToc('<p>düz</p>')[1] === []);
$t('okuma süresi en az 1 dk', BlogService::readingMinutes('<p>kısa</p>') === 1);
$t('okuma süresi 200 kelime/dk', BlogService::readingMinutes('<p>' . str_repeat('kelime ', 450) . '</p>') === 3);
$clean = BlogService::cleanHtml('<p onclick="x()">a</p><script>alert(1)</script><iframe src="x"></iframe><img src="a.png" onerror="y()">');
$t('cleanHtml script/iframe/olay işleyicilerini temizler', !str_contains($clean, '<script') && !str_contains($clean, 'iframe') && !str_contains($clean, 'onclick') && !str_contains($clean, 'onerror'));
$t('yorum HTML kaçışlanır', str_contains(BlogService::commentHtml('<b>x</b>'), '&lt;b&gt;'));
$t('özet kırpılır', mb_strlen(BlogService::excerptFrom('<p>' . str_repeat('a ', 300) . '</p>', 100)) <= 100);

// Görünürlük: yayında + vakti gelmiş + çöpte değil
$pdo->beginTransaction();
try {
    $uid = (int) $pdo->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetchColumn();
    $ins = $pdo->prepare('INSERT INTO blog_posts (user_id, slug, title, status, published_at, deleted_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())');
    $ins->execute([$uid, 'st-live', 'x', 'published', date('Y-m-d H:i:s', time() - 60), null]);
    $ins->execute([$uid, 'st-future', 'x', 'published', date('Y-m-d H:i:s', time() + 3600), null]);
    $ins->execute([$uid, 'st-draft', 'x', 'draft', null, null]);
    $ins->execute([$uid, 'st-trash', 'x', 'published', date('Y-m-d H:i:s', time() - 60), date('Y-m-d H:i:s')]);
    $ins->execute([$uid, 'st-pending', 'x', 'pending', null, null]);
    $slugs = Post::live()->where('slug', 'like', 'st-%')->pluck('slug')->all();
    $t('yalnız yayında+vakti gelmiş+çöpte olmayan görünür', $slugs === ['st-live']);
    $t('uniqueSlug çakışmada sayı ekler', BlogService::uniqueSlug('st-live') === 'st-live-2');
} finally {
    $pdo->rollBack();
}

echo $fail === 0 ? "\nTümü geçti\n" : "\n$fail test başarısız\n";
exit($fail === 0 ? 0 : 1);
