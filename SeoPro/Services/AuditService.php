<?php

declare(strict_types=1);

namespace Plugins\SeoPro\Services;

use Illuminate\Database\Capsule\Manager as DB;
use Plugins\SeoPro\Models\SeoForumMeta;

/**
 * SEO denetimi: forum/konu/makale/sayfa için kural tablosuyla puan (0-100) ve sorun listesi.
 * Senkron çalışır, tek taramada üst sınırlı (forum+sayfa tümü, makale 500, konu 2000 – en yeniler).
 */
final class AuditService
{
    /** kod => [önem, ceza] */
    public const RULES = [
        'title_short' => ['warn', 5], 'title_long' => ['warn', 5], 'desc_missing' => ['bad', 15], 'desc_short' => ['warn', 5],
        'thin_content' => ['bad', 15], 'no_replies' => ['info', 3], 'dup_title' => ['bad', 10], 'noindex' => ['info', 0],
        'no_image' => ['warn', 5],
    ];

    /** @return array{scanned:int, avg:int} */
    public static function run(): array
    {
        $now = date('Y-m-d H:i:s');
        $rows = [];
        $meta = SeoForumMeta::query()->whereIn('target_type', ['forum', 'category', 'article_category'])->get();
        $forumMeta = [];
        foreach ($meta as $m) {
            $forumMeta[$m->target_type . ':' . $m->target_id] = $m;
        }

        foreach (DB::table('forums')->get(['id', 'name', 'slug', 'parent_id', 'category_id', 'description', 'topic_count', 'indexing_mode']) as $f) {
            $own = $forumMeta['forum:' . $f->id] ?? null;
            $parent = $f->parent_id ? ($forumMeta['forum:' . $f->parent_id] ?? null) : null;
            $cat = $forumMeta['category:' . $f->category_id] ?? $forumMeta['article_category:' . $f->category_id] ?? null;
            $desc = (string) ($own->meta_desc ?? $parent->meta_desc ?? $cat->meta_desc ?? $f->description ?? '');
            $title = (string) ($own->title_tpl ?? $f->name);
            $noindex = ($own && $own->robots_index !== null && (int) $own->robots_index === 0) || (int) $f->indexing_mode === 0;
            $rows[] = self::row('forum', (int) $f->id, '/forum/' . $f->slug, $title, $desc, 0, $noindex, false, (int) $f->topic_count === 0 ? false : true, true);
        }
        foreach (DB::table('pages')->where('is_active', 1)->get(['id', 'slug', 'title', 'body']) as $p) {
            $txt = VariableEngine::clean((string) $p->body);
            $rows[] = self::row('page', (int) $p->id, '/page/' . $p->slug, (string) $p->title, VariableEngine::cut($txt, 160), str_word_count($txt), false, false, true, false);
        }
        foreach (['article' => 500, 'topic' => 2000] as $type => $limit) {
            $q = DB::table('topics as t')->leftJoin('posts as p', 'p.id', '=', 't.first_post_id')
                ->where('t.status', \App\Models\Topic::STATUS_PUBLISHED)->where('t.is_private', 0)->whereNull('t.deleted_at');
            $type === 'article' ? $q->where('t.type', 'article') : $q->whereRaw("COALESCE(t.type,'topic') <> 'article'");
            foreach ($q->orderByDesc('t.id')->limit($limit)->get(['t.id', 't.title', 't.reply_count', 't.created_at', DB::raw('SUBSTRING(p.body, 1, 3000) AS body')]) as $t) {
                $txt = VariableEngine::clean((string) $t->body);
                $old = $t->created_at && strtotime((string) $t->created_at) < time() - 86400 * 30;
                $rows[] = self::row($type, (int) $t->id, '/' . ($type === 'article' ? 'article' : 'topic') . '/' . $t->id, (string) $t->title, VariableEngine::cut($txt, 160), str_word_count($txt), false, $old && (int) $t->reply_count === 0, true, $type === 'article' && stripos((string) $t->body, '<img') === false && stripos((string) $t->body, '[img') === false);
            }
        }

        // Yinelenen başlıklar
        $count = [];
        foreach ($rows as $r) {
            $count[$r['title_hash']] = ($count[$r['title_hash']] ?? 0) + 1;
        }
        foreach ($rows as &$r) {
            if ($count[$r['title_hash']] > 1) {
                $r['issues'][] = ['code' => 'dup_title', 'sev' => 'bad'];
                $r['score'] = max(0, $r['score'] - self::RULES['dup_title'][1]);
            }
            $r['issues'] = json_encode($r['issues'], JSON_UNESCAPED_UNICODE);
        }
        unset($r);

        DB::table('seo_audit_results')->truncate();
        foreach (array_chunk($rows, 300) as $chunk) {
            DB::table('seo_audit_results')->insert(array_map(fn ($r) => $r + ['checked_at' => $now], $chunk));
        }
        SeoSettings::set('audit_last_run', $now);
        $avg = $rows ? (int) round(array_sum(array_column($rows, 'score')) / count($rows)) : 100;
        SeoSettings::set('audit_score', (string) $avg);

        return ['scanned' => count($rows), 'avg' => $avg];
    }

    /** @return array<string,mixed> */
    private static function row(string $type, int $id, string $url, string $title, string $desc, int $words, bool $noindex, bool $noReplies, bool $checkThin, bool $noImage): array
    {
        $issues = [];
        $score = 100;
        $add = static function (string $code) use (&$issues, &$score): void {
            $issues[] = ['code' => $code, 'sev' => AuditService::RULES[$code][0]];
            $score -= AuditService::RULES[$code][1];
        };
        $tl = mb_strlen(trim($title));
        $dl = mb_strlen(trim($desc));
        if ($tl < 20) {
            $add('title_short');
        } elseif ($tl > 70) {
            $add('title_long');
        }
        if ($dl === 0) {
            $add('desc_missing');
        } elseif ($dl < 70) {
            $add('desc_short');
        }
        if ($checkThin && $type !== 'forum' && $words < 100) {
            $add('thin_content');
        }
        if ($noReplies) {
            $add('no_replies');
        }
        if ($noImage) {
            $add('no_image');
        }
        if ($noindex) {
            $add('noindex');
        }

        return ['url_type' => $type, 'content_id' => $id, 'url' => mb_substr($url, 0, 500), 'score' => max(0, $score), 'issues' => $issues,
            'title_len' => $tl, 'desc_len' => $dl, 'word_count' => $words, 'title_hash' => md5(mb_strtolower(trim($title))), 'desc_hash' => md5(mb_strtolower(trim($desc))),
            'is_indexable' => $noindex ? 0 : 1];
    }
}
