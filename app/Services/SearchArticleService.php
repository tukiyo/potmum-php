<?php
declare(strict_types=1);

namespace Potmum\Services;

use Potmum\Core\Database;
use Potmum\Core\View;
use Potmum\Models\Article;

class SearchArticleService
{
    /**
     * Search articles with Japanese full-text optimization:
     * - Full-width / half-width / case / katakana-hiragana normalization
     * - SQLite FTS5 trigram index acceleration for 3+ char keywords
     * - Accurate 1-2 char Japanese matching with ESCAPE '\'
     * - Multi-keyword AND (half-width & full-width spaces), "exact phrase", -exclude, tag:name
     * - Relevance ranking (title > tag > body) or newest sort
     * - Highlighted body snippets
     */
    public static function search(?int $viewerUserId, string $query, int $page = 1, int $perPage = 20, string $sort = 'relevance'): array
    {
        SearchIndexService::ensureSynced();

        $query = trim(mb_substr($query, 0, 128, 'UTF-8'));
        $page = max(1, min(100, $page));
        $perPage = max(1, min(25, $perPage));
        $offset = ($page - 1) * $perPage;
        if (!in_array($sort, ['relevance', 'newest'], true)) {
            $sort = 'relevance';
        }

        $parsed = self::parseQuery($query);

        $whereParts = [];
        $params = [];

        if ($viewerUserId !== null) {
            $whereParts[] = '(a.publish_type = ? OR (a.user_id = ? AND a.publish_type != ?))';
            $params[] = Article::PUBLISH_PUBLIC;
            $params[] = $viewerUserId;
            $params[] = Article::PUBLISH_DRAFT;
        } else {
            $whereParts[] = 'a.publish_type = ?';
            $params[] = Article::PUBLISH_PUBLIC;
        }

        $useFts = SearchIndexService::isFtsTrigramAvailable();
        $scoreParts = [];
        $scoreParams = [];

        // Positive terms & phrases (AND)
        foreach ($parsed['include'] as $rawTerm) {
            $norm = SearchIndexService::normalize($rawTerm);
            if ($norm === '') {
                continue;
            }
            $escapedLike = '%' . self::escapeLike($norm) . '%';

            if ($useFts && mb_strlen($norm, 'UTF-8') >= 3) {
                $ftsLiteral = '"' . str_replace('"', '""', $norm) . '"';
                $whereParts[] = "a.id IN (SELECT article_id FROM article_search_fts WHERE article_search_fts MATCH ?)";
                $params[] = $ftsLiteral;
            } else {
                $whereParts[] = "(si.norm_title LIKE ? ESCAPE '\\' OR si.norm_tags LIKE ? ESCAPE '\\' OR si.norm_body LIKE ? ESCAPE '\\')";
                $params[] = $escapedLike;
                $params[] = $escapedLike;
                $params[] = $escapedLike;
            }

            // Relevance score: Title (+10) > Tag (+5) > Body (+1)
            $scoreParts[] = "(CASE WHEN si.norm_title LIKE ? ESCAPE '\\' THEN 10 ELSE 0 END"
                . " + CASE WHEN si.norm_tags LIKE ? ESCAPE '\\' THEN 5 ELSE 0 END"
                . " + CASE WHEN si.norm_body LIKE ? ESCAPE '\\' THEN 1 ELSE 0 END)";
            $scoreParams[] = $escapedLike;
            $scoreParams[] = $escapedLike;
            $scoreParams[] = $escapedLike;
        }

        // Tag filters (tag:xxx)
        foreach ($parsed['tags'] as $rawTag) {
            $normTag = SearchIndexService::normalize($rawTag);
            if ($normTag === '') {
                continue;
            }
            $escapedLike = '%' . self::escapeLike($normTag) . '%';
            $whereParts[] = "si.norm_tags LIKE ? ESCAPE '\\'";
            $params[] = $escapedLike;
        }

        // Excluded terms (-xxx)
        foreach ($parsed['exclude'] as $rawEx) {
            $normEx = SearchIndexService::normalize($rawEx);
            if ($normEx === '') {
                continue;
            }
            $escapedLike = '%' . self::escapeLike($normEx) . '%';
            $whereParts[] = "NOT (si.norm_title LIKE ? ESCAPE '\\' OR si.norm_tags LIKE ? ESCAPE '\\' OR si.norm_body LIKE ? ESCAPE '\\')";
            $params[] = $escapedLike;
            $params[] = $escapedLike;
            $params[] = $escapedLike;
        }

        $whereSql = implode(' AND ', $whereParts);

        $total = (int)Database::fetchValue(
            "SELECT COUNT(*)
             FROM articles a
             INNER JOIN article_search_index si ON si.article_id = a.id
             WHERE {$whereSql}",
            $params
        );

        if ($sort === 'relevance' && !empty($scoreParts)) {
            $scoreExpr = implode(' + ', $scoreParts);
            $selectScore = ", ({$scoreExpr}) AS relevance_score";
            $orderSql = 'relevance_score DESC, a.published_at DESC, a.created_at DESC';
            $queryParams = array_merge($scoreParams, $params, [$perPage, $offset]);
        } else {
            $selectScore = ', 0 AS relevance_score';
            $orderSql = 'a.published_at DESC, a.created_at DESC';
            $queryParams = array_merge($params, [$perPage, $offset]);
        }

        \Potmum\Models\User::ensureAvatarColumn();
        $items = Database::fetchAll(
            "SELECT a.*, u.name AS user_name, u.email AS user_email, u.avatar AS user_avatar, si.raw_body AS search_raw_body{$selectScore}
             FROM articles a
             INNER JOIN users u ON u.id = a.user_id
             INNER JOIN article_search_index si ON si.article_id = a.id
             WHERE {$whereSql}
             ORDER BY {$orderSql}
             LIMIT ? OFFSET ?",
            $queryParams
        );

        $items = Article::attachTags($items);

        // Attach highlighted snippets around matched terms
        $highlightTerms = $parsed['include'];
        foreach ($items as &$item) {
            $rawBody = (string)($item['search_raw_body'] ?? '');
            $item['search_snippet_html'] = self::buildSnippetHtml($rawBody, $highlightTerms);
            unset($item['search_raw_body']);
        }
        unset($item);

        return [
            'query' => $query,
            'sort' => $sort,
            'terms' => $parsed,
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => max(1, (int)ceil($total / $perPage)),
        ];
    }

    /**
     * Parse search query supporting:
     * - Half-width & full-width space separation
     * - Quoted phrases: "exact phrase"
     * - Exclusion: -word
     * - Tag filter: tag:php
     *
     * @return array{include:string[], exclude:string[], tags:string[]}
     */
    public static function parseQuery(string $query): array
    {
        $include = [];
        $exclude = [];
        $tags = [];

        if ($query === '') {
            return ['include' => [], 'exclude' => [], 'tags' => []];
        }

        // Tokenize quoted phrases and space/full-width-space separated words
        preg_match_all('/(-?"[^"]+"|[^\s\p{Z}]+)/u', $query, $matches);
        foreach ($matches[1] ?? [] as $token) {
            $token = trim($token);
            if ($token === '' || $token === '-') {
                continue;
            }
            if (str_starts_with($token, '-') && mb_strlen($token, 'UTF-8') > 1) {
                $val = trim(substr($token, 1), '"');
                if ($val !== '') {
                    $exclude[] = $val;
                }
            } elseif (preg_match('/^tag:(.+)$/iu', $token, $tm)) {
                $val = trim($tm[1], '"');
                if ($val !== '') {
                    $tags[] = $val;
                }
            } else {
                $val = trim($token, '"');
                if ($val !== '') {
                    $include[] = $val;
                }
            }
        }

        return [
            'include' => array_values(array_unique($include)),
            'exclude' => array_values(array_unique($exclude)),
            'tags' => array_values(array_unique($tags)),
        ];
    }

    /**
     * Build a safe HTML snippet (~140 chars) centered around the first matched Japanese/ASCII term
     * with <mark> highlighting (handles full-width/half-width and katakana/hiragana differences).
     */
    public static function buildSnippetHtml(string $rawBody, array $terms, int $maxLen = 140): string
    {
        $rawBody = trim($rawBody);
        if ($rawBody === '') {
            return '';
        }

        $bodyLen = mb_strlen($rawBody, 'UTF-8');
        $normTerms = [];
        foreach ($terms as $t) {
            $nt = SearchIndexService::normalize($t);
            if ($nt !== '') {
                $normTerms[] = $nt;
            }
        }

        // Fast C-level search in normalized text to locate approximate match window
        $start = 0;
        if (!empty($normTerms)) {
            $normFull = SearchIndexService::normalize($rawBody);
            $bestOffset = null;
            foreach ($normTerms as $nt) {
                $p = mb_strpos($normFull, $nt, 0, 'UTF-8');
                if ($p !== false && ($bestOffset === null || $p < $bestOffset)) {
                    $bestOffset = $p;
                }
            }
            if ($bestOffset !== null) {
                $start = max(0, $bestOffset - 40);
                // If rawBody had multiple spaces/newlines collapsed, ensure the matched term is inside window
                $candidate = mb_substr($rawBody, $start, $maxLen, 'UTF-8');
                $candNorm = SearchIndexService::normalize($candidate);
                $foundInWindow = false;
                foreach ($normTerms as $nt) {
                    if (mb_strpos($candNorm, $nt, 0, 'UTF-8') !== false) {
                        $foundInWindow = true;
                        break;
                    }
                }
                if (!$foundInWindow) {
                    $start = 0;
                }
            }
        }

        $excerpt = mb_substr($rawBody, $start, $maxLen, 'UTF-8');
        $prefix = $start > 0 ? '…' : '';
        $suffix = ($start + $maxLen) < $bodyLen ? '…' : '';

        if (empty($normTerms)) {
            return View::e($prefix . $excerpt . $suffix);
        }

        // Highlight matched spans inside the excerpt using normalized scanning
        $exLen = mb_strlen($excerpt, 'UTF-8');
        $exNormChars = [];
        $offsetToRaw = [];
        $exNormFull = '';
        for ($i = 0; $i < $exLen; $i++) {
            $ch = mb_substr($excerpt, $i, 1, 'UTF-8');
            $nch = SearchIndexService::normalize($ch);
            $nlen = mb_strlen($nch, 'UTF-8');
            for ($k = 0; $k < $nlen; $k++) {
                $offsetToRaw[] = $i;
            }
            $exNormFull .= $nch;
            $exNormChars[$i] = $ch;
        }

        $highlightFlags = array_fill(0, $exLen, false);
        foreach ($normTerms as $nt) {
            $tLen = mb_strlen($nt, 'UTF-8');
            if ($tLen === 0) {
                continue;
            }
            $searchFrom = 0;
            while (($pos = mb_strpos($exNormFull, $nt, $searchFrom, 'UTF-8')) !== false) {
                for ($j = $pos; $j < $pos + $tLen && isset($offsetToRaw[$j]); $j++) {
                    $highlightFlags[$offsetToRaw[$j]] = true;
                }
                $searchFrom = $pos + $tLen;
            }
        }

        $html = View::e($prefix);
        $inMark = false;
        $buf = '';
        for ($i = 0; $i < $exLen; $i++) {
            $flag = $highlightFlags[$i];
            if ($flag !== $inMark) {
                if ($buf !== '') {
                    $html .= $inMark ? '<mark>' . View::e($buf) . '</mark>' : View::e($buf);
                    $buf = '';
                }
                $inMark = $flag;
            }
            $buf .= $exNormChars[$i];
        }
        if ($buf !== '') {
            $html .= $inMark ? '<mark>' . View::e($buf) . '</mark>' : View::e($buf);
        }
        $html .= View::e($suffix);

        return $html;
    }

    private static function escapeLike(string $str): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $str);
    }
}
