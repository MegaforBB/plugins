<?php

declare(strict_types=1);

namespace Plugins\Showcase\Services;

use App\Models\User;
use App\Services\Alerts\UserAlertService;
use App\Services\ImageProcessor;
use App\Services\StorageService;
use Forecor\Core\Str;
use Illuminate\Database\Capsule\Manager as DB;
use Plugins\Showcase\Models\Item;
use Plugins\Showcase\Models\Review;
use Plugins\Showcase\Models\Setting;

/**
 * Vitrin yardımcıları: slug, içerik temizleme, dosya/görsel kaydı, sayaçlar, bildirim, zorunlu alan denetimi.
 * Tek sınıf: parçalamaya değecek kadar büyümedi.
 */
final class ShowcaseService
{
    /** /vitrin/{slug} ile çakışan sabit yollar: slug olamaz. */
    public const RESERVED = ['yeni', 'panelim', 'kategori', 'kullanici', 'siparis', 'rapor', 'taslak', 'tepki', 'yorum', 'varlik'];

    public const VERSION_RE = '/^\d+(\.\d+){0,3}([-.][0-9A-Za-z]+)?$/';

    public static function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = mb_substr(Str::slug($title), 0, 120) ?: 'kaynak';
        if (in_array($base, self::RESERVED, true)) {
            $base .= '-kaynak';
        }
        $slug = $base;
        $i = 2;
        while (Item::query()->where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base . '-' . $i++;
        }

        return $slug;
    }

    /**
     * Editör HTML'i: önce dar etiket listesi (çekirdek temizleyici iframe/embed/input/video'ya izin verir; vitrinde istemiyoruz),
     * sonra çekirdek temizleyici (olay işleyicileri, style süzgeci).
     */
    public static function cleanHtml(string $html): string
    {
        $narrow = '<p><br><strong><b><em><i><u><a><ul><ol><li><img><h2><h3><h4><h5><h6><blockquote><code><pre><span><table><thead><tbody><tr><th><td><hr><s><del><sub><sup><details><summary>';

        return core_sanitize_html(strip_tags($html, $narrow));
    }

    /**
     * Kullanıcı metnini gösterim HTML'ine çevirir: etiket içeriyorsa dar temizleyiciden, düz metinse kaçışlanıp satır sonları <br> olur.
     */
    public static function render(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }
        if (preg_match('/<\s*(p|br|h[1-6]|ul|ol|li|pre|code|table|blockquote|strong|em|a)\b/i', $raw)) {
            return self::cleanHtml($raw);
        }
        $paras = preg_split('/\R{2,}/', htmlspecialchars($raw, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) ?: [];

        return implode('', array_map(static fn ($p) => '<p>' . nl2br(trim($p), false) . '</p>', $paras));
    }

    /** Yalnız http(s) bağlantıları kabul edilir (javascript: vb. reddedilir). Boş = geçersiz/yok. */
    public static function safeUrl(string $url): string
    {
        $url = trim($url);

        return ($url !== '' && mb_strlen($url) <= 255 && preg_match('#^https?://[^\s<>"\']+$#i', $url)) ? $url : '';
    }

    public static function basePath(): string
    {
        return rtrim((string) app()?->getBasePath(), '/\\');
    }

    /** Özel indirme dizini (web kökü dışı, uploads/ DEĞİL). */
    public static function filesDir(): string
    {
        $dir = self::basePath() . '/Content/storage/showcase/files';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return $dir;
    }

    /** Kapak/ekran görüntüsü: jpg/png/webp, boyut sınırı, WebP'ye yeniden kodlanır. Başarıda 'uploads/showcase/..' yolu. */
    public static function saveImage(array $file, int $maxMb, ?string &$err = null): ?string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            $err = lang('showcase.err_upload');

            return null;
        }
        if ((int) $file['size'] > $maxMb * 1048576) {
            $err = lang('showcase.err_image_big', ['mb' => $maxMb]);

            return null;
        }
        $info = @getimagesize((string) $file['tmp_name']);
        if (!$info || !in_array($info['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true)) {
            $err = lang('showcase.err_image_type');

            return null;
        }
        $webp = ImageProcessor::processToWebp((string) $file['tmp_name']);
        if ($webp === null) {
            $err = lang('showcase.err_image_type');

            return null;
        }
        $rel = 'uploads/showcase/' . bin2hex(random_bytes(12)) . '.webp';
        $ok = (new StorageService(self::basePath()))->putFile($rel, $webp);
        @unlink($webp);
        if (!$ok) {
            $err = lang('showcase.err_upload');

            return null;
        }

        return $rel;
    }

    /**
     * Paket (.zip): boyut, uzantı, MIME, sihirli bayt, zip geçerliliği (girdi sayısı / açılmış boyut sınırı),
     * SHA-256. Dosya rastgele adla özel dizine taşınır; adı istemciden gelmez.
     *
     * @return array{file_stored:string,file_orig_name:string,file_ext:string,file_size:int,file_sha256:string}|null
     */
    public static function saveVersionFile(array $file, ?string &$err = null): ?array
    {
        $tmp = (string) ($file['tmp_name'] ?? '');
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) {
            $err = lang('showcase.err_upload');

            return null;
        }
        $maxMb = max(1, Setting::int('max_file_mb', 25));
        $size = (int) filesize($tmp);
        if ($size <= 0 || $size > $maxMb * 1048576) {
            $err = lang('showcase.err_file_big', ['mb' => $maxMb]);

            return null;
        }
        $orig = basename((string) ($file['name'] ?? 'paket.zip'));
        $head = (string) @file_get_contents($tmp, false, null, 0, 4);
        if (strtolower(pathinfo($orig, PATHINFO_EXTENSION)) !== 'zip' || $head !== "PK\x03\x04") {
            $err = lang('showcase.err_file_type');

            return null;
        }
        if (class_exists(\ZipArchive::class)) {
            $zip = new \ZipArchive();
            if ($zip->open($tmp, \ZipArchive::RDONLY) !== true) {
                $err = lang('showcase.err_file_type');

                return null;
            }
            $total = 0;
            $n = $zip->numFiles;
            for ($i = 0; $i < min($n, 5001); $i++) {
                $st = $zip->statIndex($i);
                $total += (int) ($st['size'] ?? 0);
            }
            $zip->close();
            if ($n > 5000 || $total > 200 * 1048576) {
                $err = lang('showcase.err_zip_bomb');

                return null;
            }
        }
        $stored = 'sc_' . bin2hex(random_bytes(16)) . '.bin';
        if (!@move_uploaded_file($tmp, self::filesDir() . '/' . $stored)) {
            $err = lang('showcase.err_upload');

            return null;
        }

        return [
            'file_stored' => $stored,
            'file_orig_name' => mb_substr(preg_replace('/[^\w. -]/u', '_', $orig) ?? 'paket.zip', 0, 255),
            'file_ext' => 'zip',
            'file_size' => $size,
            'file_sha256' => hash_file('sha256', self::filesDir() . '/' . $stored) ?: '',
        ];
    }

    /**
     * Yeni sürüm kaydı (dosya + sürüm no + değişiklik notu + uyumluluk). Personel ya da onay kapalıysa ve öğe yayındaysa
     * doğrudan yayınlanır; aksi halde 'pending' (dosya kod içerdiğinden varsayılan olarak her sürüm incelenir).
     */
    public static function addVersion(Item $item, User $by, array $post, array $file, ?string &$err = null): ?\Plugins\Showcase\Models\Version
    {
        $ver = trim((string) ($post['version'] ?? ''));
        if ($ver === '' || !preg_match(self::VERSION_RE, $ver) || strlen($ver) > 32) {
            $err = lang('showcase.err_version');

            return null;
        }
        $log = trim((string) ($post['changelog'] ?? ''));
        if (mb_strlen($log) < 5) {
            $err = lang('showcase.err_changelog');

            return null;
        }
        if (\Plugins\Showcase\Models\Version::query()->where('item_id', $item->id)->where('version', $ver)->exists()) {
            $err = lang('showcase.err_version_exists');

            return null;
        }
        $min = trim((string) ($post['compat_min'] ?? ''));
        $max = trim((string) ($post['compat_max'] ?? ''));
        foreach ([$min, $max] as $c) {
            if ($c !== '' && !preg_match(self::VERSION_RE, $c)) {
                $err = lang('showcase.err_compat');

                return null;
            }
        }
        if ($min !== '' && $max !== '' && version_compare($min, $max, '>')) {
            $err = lang('showcase.err_compat_range');

            return null;
        }
        // Zip yüklenebilir ve/veya harici indirme bağlantısı verilebilir (ücretli kaynaklarda dosya başka yerde barındırılabilir).
        $rawUrl = trim((string) ($post['download_url'] ?? ''));
        $dl = $rawUrl === '' ? '' : self::safeUrl($rawUrl);
        if ($rawUrl !== '' && $dl === '') {
            $err = lang('showcase.err_url');

            return null;
        }
        $hasFile = !empty($file['name']) && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if (!$hasFile && $dl === '') {
            $err = lang('showcase.err_file_or_url');

            return null;
        }
        $meta = $hasFile ? self::saveVersionFile($file, $err)
            : ['file_stored' => '', 'file_orig_name' => '', 'file_ext' => 'link', 'file_size' => 0, 'file_sha256' => ''];
        if ($meta === null) {
            return null;
        }
        $meta['download_url'] = $dl !== '' ? $dl : null;
        $auto = $item->status === 'published' && (self::isStaff($by) || Setting::get('require_approval', '1') !== '1');
        $v = \Plugins\Showcase\Models\Version::query()->create($meta + [
            'item_id' => $item->id, 'user_id' => $by->id, 'version' => $ver, 'changelog' => mb_substr($log, 0, 5000),
            'compat_min' => $min ?: null, 'compat_max' => $max ?: null, 'status' => $auto ? 'published' : 'pending',
        ]);
        if ($auto) {
            self::refreshLatestVersion((int) $item->id);
        }

        return $v;
    }

    /** Öğeyi yayına alır; bekleyen sürümleri de yayınlar. */
    public static function publishItem(Item $item, ?User $by = null): void
    {
        DB::table('showcase_versions')->where('item_id', $item->id)->where('status', 'pending')->update(['status' => 'published']);
        $item->forceFill([
            'status' => 'published', 'reject_reason' => null,
            'published_at' => $item->published_at ?? now(), 'approved_by' => $by?->id,
        ])->save();
        self::refreshLatestVersion((int) $item->id);
    }

    /**
     * Onaya gönderme öncesi zorunlu alanlar. Boş dizi = gönderilebilir.
     *
     * @return list<string> eksik alanların lang anahtarları
     */
    public static function missingForSubmit(Item $item): array
    {
        $m = [];
        if (trim((string) $item->cover_path) === '') {
            $m[] = 'showcase.req_cover';
        }
        if ($item->screenshots()->count() < Setting::int('min_shots', 1)) {
            $m[] = 'showcase.req_shots';
        }
        if (!$item->versions()->exists()) {
            $m[] = 'showcase.req_file';
        }
        if (mb_strlen(trim(strip_tags((string) $item->description))) < 100) {
            $m[] = 'showcase.req_description';
        }
        if (mb_strlen(trim(strip_tags((string) $item->docs))) < 50) {
            $m[] = 'showcase.req_docs';
        }
        if (trim((string) $item->summary) === '' || !(int) $item->category_id) {
            $m[] = 'showcase.req_summary_category';
        }

        return $m;
    }

    /** Yorum/puan ve tepki sayaçlarını tablolardan yeniden hesaplar (delta hatası olmaz). */
    public static function refreshCounters(int $itemId): void
    {
        $r = DB::table('showcase_reviews')->where('item_id', $itemId)->whereNull('parent_id')->whereNull('deleted_at')
            ->where('status', 'visible')->whereNotNull('rating')
            ->selectRaw('COUNT(*) c, COALESCE(SUM(rating),0) s')->first();
        DB::table('showcase_items')->where('id', $itemId)->update([
            'review_count' => (int) ($r->c ?? 0),
            'rating_sum' => (int) ($r->s ?? 0),
            'reaction_count' => (int) DB::table('showcase_reactions')->where('item_id', $itemId)->count(),
        ]);
    }

    /** Yayındaki en yeni sürümü öğenin latest_version_id'sine yazar. */
    public static function refreshLatestVersion(int $itemId): void
    {
        $id = DB::table('showcase_versions')->where('item_id', $itemId)->where('status', 'published')->orderByDesc('id')->value('id');
        DB::table('showcase_items')->where('id', $itemId)->update(['latest_version_id' => $id]);
    }

    public static function notify(int $to, string $type, Item $item, ?User $from = null, array $extra = []): void
    {
        try {
            (new UserAlertService())->insert($to, $type, array_merge([
                'from_user_id' => $from ? (int) $from->id : 0,
                'from_username' => $from ? (string) $from->username : '',
                'item_id' => (int) $item->id,
                'slug' => (string) $item->slug,
                'title' => (string) $item->title,
                'url' => core_url('vitrin/' . $item->slug),
            ], $extra));
        } catch (\Throwable $e) {
            // Bildirim hatası iş akışını bozmasın.
        }
    }

    /** Basit sabit-pencere sınırı. true = izin var. */
    public static function throttle(string $key, int $max, int $windowSec): bool
    {
        $cache = app()?->cache();
        if (!$cache || $max <= 0) {
            return true;
        }
        $d = $cache->get('showcase.rl.' . $key) ?? ['n' => 0, 't' => time()];
        if (time() - (int) $d['t'] >= $windowSec) {
            $d = ['n' => 0, 't' => time()];
        }
        $d['n']++;
        $cache->set('showcase.rl.' . $key, $d, $windowSec + 5);

        return (int) $d['n'] <= $max;
    }

    public static function isStaff(?User $u): bool
    {
        return $u !== null && \App\Services\Moderation\ModPermissionService::can($u, 'showcase.moderate');
    }

    public static function can(?User $u, string $perm): bool
    {
        return $u !== null && \App\Services\Moderation\ModPermissionService::can($u, $perm);
    }

    /** Sürüm karşılaştırma için kısa yardımcı: kullanıcı forum sürümü aralık dışında mı. */
    public static function compatWarning(?string $min, ?string $max): bool
    {
        $cur = \App\Version::VERSION;

        return ($min && version_compare($cur, $min, '<')) || ($max && version_compare($cur, $max, '>'));
    }
}
