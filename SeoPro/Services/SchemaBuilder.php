<?php

declare(strict_types=1);

namespace Plugins\SeoPro\Services;

/**
 * JSON-LD üreticileri. Çıktı PHP dizileri; kodlama SeoHeadRenderer::json'da (güvenli).
 * Tür bayrakları seopro.schema.* ayarlarından; elle schema_extra doğrulanıp (json_decode) eklenir.
 */
final class SchemaBuilder
{
    /** @return list<array<string,mixed>> */
    public static function build(array $ctx, array $r, array $data, \Closure $P, \Closure $T, ?object $content): array
    {
        $out = [];
        $on = static fn (string $k): bool => SeoSettings::bool('schema.' . $k, true);
        $type = $ctx['type'];
        $origin = SeoResolver::origin();
        $siteName = (string) ($r['og']['site_name'] ?? '');
        $coreHasOrg = str_contains((string) ($data['schema_json'] ?? ''), 'Organization') || str_contains((string) ($data['schema_json'] ?? ''), '"WebSite"');

        if ($type === 'home' && !$coreHasOrg) {
            if ($on('organization')) {
                $org = ['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => SeoSettings::get('org.name') ?: $siteName, 'url' => $origin . core_url('')];
                if ($logo = SeoSettings::get('org.logo')) {
                    $org['logo'] = SeoResolver::abs($logo);
                }
                $same = array_values(array_filter(array_map('trim', preg_split('/\R/', SeoSettings::get('org.same_as')) ?: []), fn ($u) => preg_match('~^https?://~i', $u)));
                if ($same) {
                    $org['sameAs'] = $same;
                }
                if ($e = SeoSettings::get('org.email')) {
                    $org['email'] = $e;
                }
                $out[] = $org;
            }
            if ($on('website')) {
                $ws = ['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => $siteName, 'url' => $origin . core_url('')];
                if (SeoSettings::bool('schema.searchaction')) {
                    $ws['potentialAction'] = ['@type' => 'SearchAction', 'target' => $origin . core_url('search') . '?q={search_term_string}', 'query-input' => 'required name=search_term_string'];
                }
                $out[] = $ws;
            }
        }

        $schemaType = (string) ($P('schema_type') ?? 'auto');
        if ($schemaType === 'None') {
            return self::extra($out, $P);
        }

        if ($type === 'forum' && $on('collection')) {
            $node = ['@context' => 'https://schema.org', '@type' => $schemaType === 'WebPage' ? 'WebPage' : 'CollectionPage', 'name' => $r['title'], 'url' => $r['canonical'], 'description' => $r['description']];
            $topics = array_slice((array) ($data['topics'] ?? []), 0, 10);
            if ($topics) {
                $items = [];
                foreach ($topics as $i => $t) {
                    $items[] = ['@type' => 'ListItem', 'position' => $i + 1, 'url' => SeoResolver::topicUrl($t), 'name' => (string) $t->title];
                }
                $node['mainEntity'] = ['@type' => 'ItemList', 'itemListElement' => $items];
            }
            $out[] = $node;
        }

        if (in_array($type, ['topic', 'article'], true) && $ctx['topic']) {
            $t = $ctx['topic'];
            $tt = (string) ($T('topic_schema_type') ?? 'auto');
            $kind = $tt !== 'auto' ? $tt : ($type === 'article' ? 'Article' : (($t->type ?? '') === 'question' ? 'QAPage' : 'DiscussionForumPosting'));
            if ($kind !== 'None' && !$r['noindex']) {
                $author = ['@type' => 'Person', 'name' => (string) $t->author];
                if ($t->author !== '') {
                    $author['url'] = $origin . core_url('member/' . rawurlencode((string) $t->author));
                }
                $created = $t->created_at ? date('c', $t->created_at) : null;
                $mod = $t->last_post_at ?? $t->updated_at ?? $t->created_at;
                $modified = $mod ? date('c', $mod) : null;
                $text = $ctx['excerpt'] !== '' ? VariableEngine::cut($ctx['excerpt'], 300) : $r['description'];
                $img = $r['og']['image'] ?? '';
                if ($kind === 'Article' && $on('article')) {
                    $n = ['@context' => 'https://schema.org', '@type' => 'Article', 'headline' => mb_substr((string) $t->title, 0, 110), 'author' => $author,
                        'datePublished' => $created, 'dateModified' => $modified, 'mainEntityOfPage' => $r['canonical'], 'description' => $r['description'],
                        'publisher' => ['@type' => 'Organization', 'name' => SeoSettings::get('org.name') ?: $siteName]];
                    if ($img) {
                        $n['image'] = [$img];
                    }
                    $out[] = $n;
                } elseif ($kind === 'QAPage' && $on('discussion')) {
                    $q = ['@type' => 'Question', 'name' => (string) $t->title, 'text' => $text, 'answerCount' => (int) $t->reply_count, 'dateCreated' => $created, 'author' => $author];
                    $posts = (array) ($data['posts'] ?? []);
                    if (!empty($t->accepted_post_id)) {
                        foreach ($posts as $p) {
                            if ((int) SeoResolver::g($p, 'id', 0) === (int) $t->accepted_post_id) {
                                $q['acceptedAnswer'] = ['@type' => 'Answer', 'text' => VariableEngine::cut(VariableEngine::clean((string) SeoResolver::g($p, 'body_html', '')), 300), 'upvoteCount' => 0, 'url' => $r['canonical']];
                            }
                        }
                    }
                    $out[] = ['@context' => 'https://schema.org', '@type' => 'QAPage', 'mainEntity' => $q];
                } elseif ($on('discussion')) {
                    $n = ['@context' => 'https://schema.org', '@type' => 'DiscussionForumPosting', 'headline' => mb_substr((string) $t->title, 0, 110), 'text' => $text,
                        'author' => $author, 'datePublished' => $created, 'dateModified' => $modified, 'url' => $r['canonical'], 'mainEntityOfPage' => $r['canonical'],
                        'commentCount' => (int) $t->reply_count,
                        'interactionStatistic' => [
                            ['@type' => 'InteractionCounter', 'interactionType' => 'https://schema.org/CommentAction', 'userInteractionCount' => (int) $t->reply_count],
                            ['@type' => 'InteractionCounter', 'interactionType' => 'https://schema.org/ViewAction', 'userInteractionCount' => (int) $t->view_count],
                        ]];
                    if ($img) {
                        $n['image'] = [$img];
                    }
                    $comments = [];
                    foreach (array_slice((array) ($data['posts'] ?? []), 1, 5) as $p) {
                        $body = VariableEngine::cut(VariableEngine::clean((string) SeoResolver::g($p, 'body_html', '')), 300);
                        if ($body !== '') {
                            $c = ['@type' => 'Comment', 'text' => $body];
                            if ($un = SeoResolver::g($p, 'username')) {
                                $c['author'] = ['@type' => 'Person', 'name' => (string) $un];
                            }
                            if ($cts = SeoResolver::ts(SeoResolver::g($p, 'created_at'))) {
                                $c['dateCreated'] = date('c', $cts);
                            }
                            $comments[] = $c;
                        }
                    }
                    if ($comments) {
                        $n['comment'] = $comments;
                    }
                    $out[] = $n;
                }
            }
        }

        if ($type === 'profile' && $ctx['user'] && !$r['noindex'] && $on('profile')) {
            $u = $ctx['user'];
            $person = ['@type' => 'Person', 'name' => (string) $u->username, 'url' => $r['canonical']];
            if (!empty($u->avatar_path)) {
                $person['image'] = SeoResolver::abs((string) $u->avatar_path);
            }
            $out[] = ['@context' => 'https://schema.org', '@type' => 'ProfilePage', 'mainEntity' => $person, 'dateCreated' => $u->created_at ? $u->created_at->format('c') : null];
        }

        if ($type === 'page') {
            $out[] = ['@context' => 'https://schema.org', '@type' => 'WebPage', 'name' => $r['title'], 'url' => $r['canonical'], 'description' => $r['description']];
        }
        if ($type === 'doc') {
            $out[] = ['@context' => 'https://schema.org', '@type' => 'TechArticle', 'headline' => mb_substr($r['title'], 0, 110), 'url' => $r['canonical'], 'description' => $r['description']];
        }

        // BreadcrumbList (ana sayfa dışındaki, ≥2 öğeli yollar)
        if ($on('breadcrumb') && count((array) $r['breadcrumb']) >= 2 && $type !== '404') {
            $items = [];
            foreach (array_values((array) $r['breadcrumb']) as $i => $b) {
                $items[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => (string) $b['name'], 'item' => SeoResolver::abs((string) $b['url'])];
            }
            $out[] = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $items];
        }

        // FAQ (elle girilmiş soru-cevaplar)
        if ($content && !empty($content->faq_json)) {
            $faq = json_decode((string) $content->faq_json, true);
            if (is_array($faq)) {
                $qa = [];
                foreach ($faq as $row) {
                    if (!empty($row['q']) && !empty($row['a'])) {
                        $qa[] = ['@type' => 'Question', 'name' => (string) $row['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => (string) $row['a']]];
                    }
                }
                if ($qa) {
                    $out[] = ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $qa];
                }
            }
        }

        return self::extra($out, $P);
    }

    /** Elle girilen schema_extra: json_decode doğrulanır, yeniden kodlanır (ham metin asla basılmaz). */
    private static function extra(array $out, \Closure $P): array
    {
        $raw = $P('schema_extra');
        if ($raw) {
            $d = json_decode((string) $raw, true);
            if (is_array($d) && isset($d['@context'])) {
                $out[] = $d;
            }
        }

        return $out;
    }

    /** Kaydetmeden önce doğrulama. @return string|null hata mesajı */
    public static function validateExtra(string $raw): ?string
    {
        if (trim($raw) === '') {
            return null;
        }
        if (strlen($raw) > 20000) {
            return 'too_long';
        }
        $d = json_decode($raw, true);
        if (!is_array($d)) {
            return 'invalid_json';
        }

        return isset($d['@context']) ? null : 'no_context';
    }
}
