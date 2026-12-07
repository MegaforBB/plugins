<?php

declare(strict_types=1);

namespace Plugins\Blog\Services;

use Illuminate\Database\Capsule\Manager as DB;
use Plugins\Blog\Models\Category;
use Plugins\Blog\Models\Post;
use Plugins\Blog\Models\Setting;

/**
 * Başlangıç yazılarını gruplar (batch) halinde ve her grubu yalnız BİR kez ekler.
 * 'seeded' ayarı tamamlanan en yüksek grup numarasıdır (eski sürümde '1' = 1. grup). Yönetici silerse yazılar yeniden eklenmez.
 * Yeni grup: seed-posts*.php dosyalarına yeni 'batch' numaralı yazılar ekleyin.
 */
final class SeedService
{
    /** @return int eklenen yazı sayısı */
    public static function runOnce(): int
    {
        $done = Setting::int('seeded', 0);
        $posts = array_merge(require __DIR__ . '/seed-posts.php', require __DIR__ . '/seed-posts-2.php');
        $batches = array_unique(array_map(static fn ($p) => (int) ($p['batch'] ?? 1), $posts));
        sort($batches);
        $added = 0;
        foreach ($batches as $b) {
            if ($b <= $done) {
                continue;
            }
            // Önce işaretle: eşzamanlı ikinci bir istek aynı grubu iki kez eklemesin.
            Setting::set('seeded', (string) $b);
            try {
                $added += self::insertBatch($b, array_values(array_filter($posts, static fn ($p) => (int) ($p['batch'] ?? 1) === $b)));
            } catch (\Throwable $e) {
                error_log('[blog seed] ' . $e->getMessage());
            }
        }

        return $added;
    }

    private static function insertBatch(int $batch, array $posts): int
    {
        $author = (int) DB::table('users')->where('role_id', 1)->orderBy('id')->value('id');
        if ($author === 0) {
            $author = (int) DB::table('users')->orderBy('id')->value('id');
        }
        if ($author === 0) {
            return 0;
        }
        $now = time();
        $n = 0;
        // 1. grupta ilk yazı en yeni; sonraki gruplar öncekilerin üstüne gelir (yeni grup = yeni yazılar).
        foreach (array_reverse($posts, true) as $i => $p) {
            $cat = Category::query()->where('slug', $p['category'])->value('id');
            $body = BlogService::cleanHtml($p['body']);
            $post = Post::query()->create([
                'user_id' => $author,
                'category_id' => $cat ?: null,
                'slug' => BlogService::uniqueSlug($p['title']),
                'title' => $p['title'],
                'excerpt' => $p['excerpt'],
                'body' => $body,
                'status' => 'published',
                'is_featured' => !empty($p['featured']),
                'allow_comments' => true,
                'reading_min' => BlogService::readingMinutes($body),
                'published_at' => date('Y-m-d H:i:s', $now - $i * 60),
            ]);
            BlogService::syncTags($post, BlogService::parseTags($p['tags']));
            $n++;
        }
        BlogService::refreshCategoryCounts();
        BlogService::refreshTagCounts();

        return $n;
    }
}
