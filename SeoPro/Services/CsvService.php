<?php

declare(strict_types=1);

namespace Plugins\SeoPro\Services;

use Illuminate\Database\Capsule\Manager as DB;
use Plugins\SeoPro\Models\SeoForumMeta;

/** Forum/kategori SEO tablosunun CSV dışa/içe aktarımı. Dışa aktarmada formül enjeksiyonu önlenir; içe aktarma doğrular. */
final class CsvService
{
    public const MAX_ROWS = 5000;
    public const MAX_BYTES = 2 * 1024 * 1024;

    /** @return list<string> */
    public static function columns(): array
    {
        return array_merge(['target_type', 'target_id', 'name'], SeoForumMeta::allFields());
    }

    private static function safe(string $v): string
    {
        return ($v !== '' && strpbrk($v[0], "=+-@\t\r") !== false) ? "'" . $v : $v;
    }

    public static function export(): string
    {
        $names = [];
        foreach (DB::table('forums')->get(['id', 'name']) as $f) {
            $names['forum:' . $f->id] = $f->name;
        }
        foreach (DB::table('categories')->get(['id', 'name', 'is_article_category']) as $c) {
            $names[($c->is_article_category ? 'article_category' : 'category') . ':' . $c->id] = $c->name;
        }
        $fh = fopen('php://temp', 'w+');
        fputcsv($fh, self::columns(), ',', '"', '\\');
        $rows = [];
        foreach (SeoForumMeta::query()->orderBy('target_type')->orderBy('target_id')->get() as $m) {
            $rows[$m->target_type . ':' . $m->target_id] = $m;
        }
        // Henüz satırı olmayan forum/kategoriler de boş satırla gelir (toplu doldurma için).
        foreach ($names as $k => $name) {
            if (!isset($rows[$k])) {
                [$tt, $id] = explode(':', $k);
                $rows[$k] = new SeoForumMeta(['target_type' => $tt, 'target_id' => (int) $id]);
            }
        }
        foreach ($rows as $k => $m) {
            $line = [$m->target_type, $m->target_id, self::safe((string) ($names[$k] ?? ''))];
            foreach (SeoForumMeta::allFields() as $f) {
                $line[] = self::safe((string) ($m->{$f} ?? ''));
            }
            fputcsv($fh, $line, ',', '"', '\\');
        }
        rewind($fh);

        return "\xEF\xBB\xBF" . stream_get_contents($fh);
    }

    /**
     * @param 'fill'|'overwrite' $mode fill: yalnız boş alanları doldurur
     * @return array{ok:int, errors:list<string>}
     */
    public static function import(string $csv, string $mode, int $userId): array
    {
        $errors = [];
        $ok = 0;
        if (strlen($csv) > self::MAX_BYTES) {
            return ['ok' => 0, 'errors' => ['too_big']];
        }
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv;
        $fh = fopen('php://temp', 'w+');
        fwrite($fh, $csv);
        rewind($fh);
        $head = fgetcsv($fh, 0, ',', '"', '\\') ?: [];
        $allowed = array_flip(SeoForumMeta::allFields());
        $n = 0;
        while (($row = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
            if (++$n > self::MAX_ROWS) {
                $errors[] = 'max_rows';
                break;
            }
            $r = @array_combine($head, array_pad($row, count($head), ''));
            if (!$r || !in_array($r['target_type'] ?? '', SeoForumMeta::TARGET_TYPES, true) || (int) ($r['target_id'] ?? 0) <= 0) {
                $errors[] = "line $n: target";
                continue;
            }
            $data = [];
            foreach ($r as $col => $val) {
                if (!isset($allowed[$col]) || $val === '') {
                    continue;
                }
                $val = ltrim((string) $val, "'");
                $err = self::validate($col, $val);
                if ($err) {
                    $errors[] = "line $n: $col ($err)";
                    continue 2;
                }
                $data[$col] = self::cast($col, $val);
            }
            $m = SeoForumMeta::query()->firstOrNew(['target_type' => $r['target_type'], 'target_id' => (int) $r['target_id']]);
            foreach ($data as $col => $val) {
                if ($mode === 'overwrite' || $m->{$col} === null || $m->{$col} === '') {
                    $m->{$col} = $val;
                }
            }
            $m->updated_by = $userId;
            $m->save();
            $ok++;
        }
        SeoSettings::bump();
        SitemapService::flush();

        return ['ok' => $ok, 'errors' => $errors];
    }

    public static function validate(string $col, string $val): ?string
    {
        if (in_array($col, ['canonical_url', 'redirect_url', 'og_image', 'tw_image', 'topic_og_image'], true) && !RedirectService::safeTarget($val) && !preg_match('~^https?://~i', $val)) {
            return 'url';
        }
        if ($col === 'schema_extra' && SchemaBuilder::validateExtra($val) !== null) {
            return 'json';
        }
        if (in_array($col, SeoForumMeta::FIELDS_TRI, true) && !in_array($val, ['0', '1'], true)) {
            return 'tri';
        }
        if ($col === 'redirect_code' && !in_array((int) $val, [301, 302, 307, 308, 410], true)) {
            return 'code';
        }
        if (in_array($col, SeoForumMeta::FIELDS_DEC, true) && ((float) $val < 0 || (float) $val > 1)) {
            return 'range';
        }
        if (in_array($col, ['intro_html', 'outro_html'], true) === false && mb_strlen($val) > 5000) {
            return 'long';
        }

        return null;
    }

    public static function cast(string $col, string $val): mixed
    {
        if (in_array($col, SeoForumMeta::FIELDS_TRI, true) || in_array($col, SeoForumMeta::FIELDS_INT, true)) {
            return (int) $val;
        }
        if (in_array($col, SeoForumMeta::FIELDS_DEC, true)) {
            return round((float) $val, 1);
        }
        if (in_array($col, ['intro_html', 'outro_html'], true)) {
            return SeoResolver::safeHtml($val);
        }

        return $val;
    }
}
