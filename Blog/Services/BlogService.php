<?php

declare(strict_types=1);

namespace Plugins\Blog\Services;

use App\Models\User;
use App\Services\ImageProcessor;
use App\Services\Moderation\ModPermissionService;
use App\Services\StorageService;
use Forecor\Core\Str;
use Illuminate\Database\Capsule\Manager as DB;
use Plugins\Blog\Models\Category;
use Plugins\Blog\Models\Post;
use Plugins\Blog\Models\Setting;
use Plugins\Blog\Models\Tag;

/** Blog yardımcıları: slug, içerik temizleme, okuma süresi, içindekiler, etiketler, görsel, sayaçlar, izinler. */
final class BlogService
{
    /** /blog/{slug} ile çakışan sabit yollar: yazı slug'ı olamaz. */
    public const RESERVED = ['yaz', 'yazilarim', 'kategori', 'etiket', 'arsiv', 'yazar', 'feed', 'ara', 'yorum', 'varlik', 'sayfa'];

    private const NARROW = '<p><br><strong><b><em><i><u><a><ul><ol><li><img><h2><h3><h4><h5><h6><blockquote><code><pre><span><table><thead><tbody><tr><th><td><hr><s><del><sub><sup><figure><figcaption><details><summary>';

    public static function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = mb_substr(Str::slug($title), 0, 150) ?: 'yazi';
        if (in_array($base, self::RESERVED, true)) {
            $base .= '-yazisi';
        }
        $slug = $base;
        $i = 2;
        while (Post::query()->where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base . '-' . $i++;
        }

        return $slug;
    }

    /** Editör HTML'i: dar etiket listesi + çekirdek temizleyici (olay işleyicileri, style süzgeci). */
    public static function cleanHtml(string $html): string
    {
        return core_sanitize_html(strip_tags($html, self::NARROW));
    }

    public static function plain(string $html): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '<br />', '</li>', '</h2>', '</h3>'], ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    public static function excerptFrom(string $html, int $len = 200): string
    {
        $t = self::plain($html);

        return mb_strlen($t) <= $len ? $t : rtrim(mb_substr($t, 0, $len - 1)) . '…';
    }

    public static function readingMinutes(string $html): int
    {
        $words = preg_match_all('/[\p{L}\p{N}]+/u', self::plain($html));
        $wpm = max(100, min(400, Setting::int('words_per_min', 200)));

        return max(1, (int) ceil(((int) $words) / $wpm));
    }

    /**
     * Başlıklara (h2/h3) kimlik ekler ve içindekiler listesi üretir. @return array{0:string,1:list<array{id:string,text:string,level:int}>}
     */
    public static function withToc(string $html): array
    {
        if ($html === '' || !preg_match('/<h[23]\b/i', $html)) {
            return [$html, []];
        }
        $toc = [];
        $used = [];
        $out = preg_replace_callback('~<h([23])([^>]*)>(.*?)</h\1>~is', static function ($m) use (&$toc, &$used) {
            $text = trim(strip_tags($m[3]));
            if ($text === '') {
                return $m[0];
            }
            $id = Str::slug($text) ?: 'bolum';
            $base = $id;
            $n = 2;
            while (isset($used[$id])) {
                $id = $base . '-' . $n++;
            }
            $used[$id] = true;
            $toc[] = ['id' => $id, 'text' => $text, 'level' => (int) $m[1]];
            $attrs = preg_replace('/\sid="[^"]*"/i', '', $m[2]);

            return '<h' . $m[1] . $attrs . ' id="' . $id . '">' . $m[3] . '</h' . $m[1] . '>';
        }, $html);

        return [$out ?? $html, $toc];
    }

    /** Virgülle ayrılmış etiketleri normalleştirir (en çok 8, 2-40 karakter). @return list<string> */
    public static function parseTags(string $raw): array
    {
        $out = [];
        foreach (preg_split('/[,;\n]+/u', $raw) ?: [] as $t) {
            $t = trim((string) preg_replace('/\s+/u', ' ', strip_tags($t)));
            $t = ltrim($t, '#');
            if (mb_strlen($t) >= 2 && mb_strlen($t) <= 40 && !isset($out[mb_strtolower($t)])) {
                $out[mb_strtolower($t)] = $t;
            }
        }

        return array_slice(array_values($out), 0, 8);
    }

    public static function syncTags(Post $post, array $names): void
    {
        $ids = [];
        foreach ($names as $name) {
            $slug = mb_substr(Str::slug($name), 0, 70);
            if ($slug === '') {
                continue;
            }
            $tag = Tag::query()->firstOrCreate(['slug' => $slug], ['name' => $name]);
            $ids[] = (int) $tag->id;
        }
        $post->tags()->sync(array_values(array_unique($ids)));
        self::refreshTagCounts();
    }

    public static function refreshTagCounts(): void
    {
        DB::statement('UPDATE blog_tags t SET post_count = (SELECT COUNT(*) FROM blog_post_tag pt JOIN blog_posts p ON p.id = pt.post_id WHERE pt.tag_id = t.id AND p.status = \'published\' AND p.deleted_at IS NULL)');
    }

    public static function refreshCategoryCounts(): void
    {
        DB::statement('UPDATE blog_categories c SET post_count = (SELECT COUNT(*) FROM blog_posts p WHERE p.category_id = c.id AND p.status = \'published\' AND p.deleted_at IS NULL)');
    }

    public static function refreshPost(int $postId): void
    {
        DB::table('blog_posts')->where('id', $postId)->update([
            'comment_count' => DB::table('blog_comments')->where('post_id', $postId)->where('status', 'approved')->count(),
            'like_count' => DB::table('blog_likes')->where('post_id', $postId)->count(),
        ]);
    }

    public static function refreshAll(): void
    {
        DB::statement('UPDATE blog_posts p SET comment_count = (SELECT COUNT(*) FROM blog_comments c WHERE c.post_id = p.id AND c.status = \'approved\'), like_count = (SELECT COUNT(*) FROM blog_likes l WHERE l.post_id = p.id)');
        self::refreshCategoryCounts();
        self::refreshTagCounts();
    }

    public static function basePath(): string
    {
        return rtrim((string) app()?->getBasePath(), '/\\');
    }

    /** Kapak: jpg/png/webp, boyut sınırı, WebP'ye yeniden kodlanır. Başarıda 'uploads/blog/..' yolu. */
    public static function saveImage(array $file, int $maxMb, ?string &$err = null): ?string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            $err = lang('blog.err_upload');

            return null;
        }
        if ((int) $file['size'] > $maxMb * 1048576) {
            $err = lang('blog.err_image_big', ['mb' => $maxMb]);

            return null;
        }
        $info = @getimagesize((string) $file['tmp_name']);
        if (!$info || !in_array($info['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true)) {
            $err = lang('blog.err_image_type');

            return null;
        }
        $webp = ImageProcessor::processToWebp((string) $file['tmp_name']);
        if ($webp === null) {
            $err = lang('blog.err_image_type');

            return null;
        }
        $rel = 'uploads/blog/' . bin2hex(random_bytes(12)) . '.webp';
        $ok = (new StorageService(self::basePath()))->putFile($rel, $webp);
        @unlink($webp);
        if (!$ok) {
            $err = lang('blog.err_upload');

            return null;
        }

        return $rel;
    }

    /** Basit sabit-pencere sınırı. true = izin var. */
    public static function throttle(string $key, int $max, int $windowSec): bool
    {
        $cache = app()?->cache();
        if (!$cache || $max <= 0) {
            return true;
        }
        $d = $cache->get('blog.rl.' . $key) ?? ['n' => 0, 't' => time()];
        if (time() - (int) $d['t'] >= $windowSec) {
            $d = ['n' => 0, 't' => time()];
        }
        $d['n']++;
        $cache->set('blog.rl.' . $key, $d, $windowSec + 5);

        return (int) $d['n'] <= $max;
    }

    public static function can(?User $u, string $perm): bool
    {
        return $u !== null && ModPermissionService::can($u, $perm);
    }

    public static function isStaff(?User $u): bool
    {
        return self::can($u, 'blog.moderate');
    }

    /** Yorum metni: düz metin, kaçışlanır; satır sonları korunur. */
    public static function commentHtml(string $raw): string
    {
        $paras = preg_split('/\R{2,}/', htmlspecialchars(trim($raw), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) ?: [];

        return implode('', array_map(static fn ($p) => '<p>' . nl2br(trim($p), false) . '</p>', $paras));
    }

    /** @return list<Category> */
    public static function categories(bool $onlyActive = true)
    {
        return Category::query()->when($onlyActive, fn ($q) => $q->where('is_active', 1))->orderBy('sort_order')->orderBy('name')->get();
    }

    public static function origin(): string
    {
        return rtrim((string) core_config('app.url', ''), '/');
    }
}
