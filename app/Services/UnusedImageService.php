<?php
declare(strict_types=1);

namespace Potmum\Services;

use Potmum\Core\Config;
use Potmum\Core\Database;
use Potmum\Models\AttachmentFile;

/**
 * Analyzes uploaded images (both DB attachment_files and physical files on disk)
 * to identify unused images and safely delete them.
 */
class UnusedImageService
{
    /**
     * Scan all attachment files and classify their usage status.
     *
     * Status values:
     * - 'used': Referenced in at least one current article (latest revision) or comment
     * - 'past_revision_only': Not in any current article/comment, only in older edit history
     * - 'unused': Not referenced anywhere (neither current articles, comments, nor past revisions)
     *
     * @param int|null $filterUserId If non-null, restrict DB attachment_files to this uploader.
     * @return array{
     *   items: array<int, array>,
     *   orphans: array<int, array>,
     *   summary: array{
     *     total_count:int,
     *     used_count:int,
     *     unused_current_count:int,
     *     completely_unused_count:int,
     *     past_revision_only_count:int,
     *     orphan_count:int,
     *     total_bytes:int,
     *     reclaimable_bytes:int,
     *     orphan_bytes:int
     *   }
     * }
     */
    public static function analyze(?int $filterUserId = null): array
    {
        $attachments = AttachmentFile::all($filterUserId);

        // 1. Fetch current (latest revision) bodies of ALL articles (including drafts & private)
        $currentArticles = Database::fetchAll(
            'SELECT a.id, a.title, a.publish_type, a.newest_revision_id, u.name AS user_name, COALESCE(r.body, \'\') AS body
             FROM articles a
             INNER JOIN users u ON u.id = a.user_id
             LEFT JOIN revisions r ON r.id = a.newest_revision_id'
        );

        // 2. Fetch all comments
        $comments = Database::fetchAll(
            'SELECT c.id, c.article_id, a.title AS article_title, au.name AS article_user_name, COALESCE(c.body, \'\') AS body
             FROM comments c
             LEFT JOIN articles a ON a.id = c.article_id
             LEFT JOIN users au ON au.id = a.user_id'
        );

        // 3. Fetch past revisions (revisions that are NOT any article's newest_revision_id)
        $newestRevIds = [];
        foreach ($currentArticles as $art) {
            if (!empty($art['newest_revision_id'])) {
                $newestRevIds[(int)$art['newest_revision_id']] = true;
            }
        }
        $allRevisions = Database::fetchAll(
            'SELECT r.id, r.article_id, a.title AS article_title, au.name AS article_user_name, COALESCE(r.body, \'\') AS body
             FROM revisions r
             LEFT JOIN articles a ON a.id = r.article_id
             LEFT JOIN users au ON au.id = a.user_id'
        );
        $pastRevisions = [];
        foreach ($allRevisions as $rev) {
            if (!isset($newestRevIds[(int)$rev['id']])) {
                $pastRevisions[] = $rev;
            }
        }

        // Track all DB filenames (globally, even if filtered by user) for orphan detection
        $allDbFiles = $filterUserId === null
            ? $attachments
            : AttachmentFile::all(null);
        $dbFilenameSet = [];
        foreach ($allDbFiles as $row) {
            $dbFilenameSet[basename((string)$row['file'])] = true;
        }

        $items = [];
        $summary = [
            'total_count' => 0,
            'used_count' => 0,
            'unused_current_count' => 0,
            'completely_unused_count' => 0,
            'past_revision_only_count' => 0,
            'orphan_count' => 0,
            'total_bytes' => 0,
            'reclaimable_bytes' => 0,
            'orphan_bytes' => 0,
        ];

        foreach ($attachments as $att) {
            $filename = basename((string)$att['file']);
            if ($filename === '') {
                continue;
            }

            $diskPath = AttachmentFile::diskPath($filename);
            $existsOnDisk = is_file($diskPath);
            $sizeBytes = $existsOnDisk ? (int)(filesize($diskPath) ?: 0) : 0;

            $usage = self::findReferences($filename, $currentArticles, $comments, $pastRevisions);

            if (!empty($usage['current_articles']) || !empty($usage['comments'])) {
                $status = 'used';
                $summary['used_count']++;
            } elseif (!empty($usage['past_revisions'])) {
                $status = 'past_revision_only';
                $summary['past_revision_only_count']++;
                $summary['unused_current_count']++;
                $summary['reclaimable_bytes'] += $sizeBytes;
            } else {
                $status = 'unused';
                $summary['completely_unused_count']++;
                $summary['unused_current_count']++;
                $summary['reclaimable_bytes'] += $sizeBytes;
            }

            $summary['total_count']++;
            $summary['total_bytes'] += $sizeBytes;

            $items[] = [
                'id' => (int)$att['id'],
                'user_id' => (int)$att['user_id'],
                'user_name' => (string)($att['user_name'] ?? 'unknown'),
                'file' => $filename,
                'url' => AttachmentFile::publicUrl($filename),
                'exists_on_disk' => $existsOnDisk,
                'size_bytes' => $sizeBytes,
                'created_at' => (string)$att['created_at'],
                'status' => $status,
                'current_articles' => $usage['current_articles'],
                'comments' => $usage['comments'],
                'past_revisions' => $usage['past_revisions'],
            ];
        }

        // Detect orphan files physically on disk that are not registered in attachment_files
        $orphans = [];
        if ($filterUserId === null) {
            $uploadDir = rtrim((string)Config::get('uploads.dir'), '/');
            $allowedExts = (array)Config::get('uploads.allowed_extensions', ['jpg', 'jpeg', 'gif', 'png', 'webp']);
            if (is_dir($uploadDir)) {
                $entries = scandir($uploadDir) ?: [];
                foreach ($entries as $entry) {
                    if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.')) {
                        continue;
                    }
                    $full = $uploadDir . '/' . $entry;
                    if (!is_file($full)) {
                        continue;
                    }
                    $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
                    if (!in_array($ext, $allowedExts, true)) {
                        continue;
                    }
                    if (isset($dbFilenameSet[$entry])) {
                        continue;
                    }

                    $sizeBytes = (int)(filesize($full) ?: 0);
                    $usage = self::findReferences($entry, $currentArticles, $comments, $pastRevisions);
                    $isUsed = !empty($usage['current_articles']) || !empty($usage['comments']);
                    $status = $isUsed
                        ? 'used'
                        : (!empty($usage['past_revisions']) ? 'past_revision_only' : 'unused');

                    $orphans[] = [
                        'file' => $entry,
                        'url' => AttachmentFile::publicUrl($entry),
                        'size_bytes' => $sizeBytes,
                        'modified_at' => date('Y-m-d H:i:s', (int)(filemtime($full) ?: time())),
                        'status' => $status,
                        'current_articles' => $usage['current_articles'],
                        'comments' => $usage['comments'],
                        'past_revisions' => $usage['past_revisions'],
                    ];
                    $summary['orphan_count']++;
                    if (!$isUsed) {
                        $summary['orphan_bytes'] += $sizeBytes;
                    }
                }
            }
        }

        return [
            'items' => $items,
            'orphans' => $orphans,
            'summary' => $summary,
        ];
    }

    private static function findReferences(string $filename, array $currentArticles, array $comments, array $pastRevisions): array
    {
        $refCurrent = [];
        foreach ($currentArticles as $art) {
            if ($art['body'] !== '' && str_contains($art['body'], $filename)) {
                $refCurrent[] = [
                    'id' => (string)$art['id'],
                    'title' => (string)$art['title'],
                    'user_name' => (string)$art['user_name'],
                    'publish_type' => (int)$art['publish_type'],
                ];
            }
        }

        $refComments = [];
        foreach ($comments as $c) {
            if ($c['body'] !== '' && str_contains($c['body'], $filename)) {
                $refComments[] = [
                    'id' => (int)$c['id'],
                    'article_id' => (string)$c['article_id'],
                    'article_title' => (string)($c['article_title'] ?? ''),
                    'article_user_name' => (string)($c['article_user_name'] ?? ''),
                ];
            }
        }

        $refPast = [];
        $seenPastArticleIds = [];
        foreach ($pastRevisions as $rev) {
            if ($rev['body'] !== '' && str_contains($rev['body'], $filename)) {
                $aid = (string)$rev['article_id'];
                if (!isset($seenPastArticleIds[$aid])) {
                    $seenPastArticleIds[$aid] = true;
                    $refPast[] = [
                        'revision_id' => (int)$rev['id'],
                        'article_id' => $aid,
                        'article_title' => (string)($rev['article_title'] ?? '(削除済み記事)'),
                        'article_user_name' => (string)($rev['article_user_name'] ?? ''),
                    ];
                }
            }
        }

        return [
            'current_articles' => $refCurrent,
            'comments' => $refComments,
            'past_revisions' => $refPast,
        ];
    }

    /**
     * Delete specific attachment_file IDs (DB record + physical file).
     *
     * @param int[] $ids
     * @param int|null $restrictUserId If set, only delete records owned by this user.
     * @param bool $allowDeleteInUse Whether to allow deleting images currently in use.
     * @return array{deleted_count:int, skipped_count:int, freed_bytes:int}
     */
    public static function deleteByIds(array $ids, ?int $restrictUserId = null, bool $allowDeleteInUse = false): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (empty($ids)) {
            return ['deleted_count' => 0, 'skipped_count' => 0, 'freed_bytes' => 0];
        }

        $analysis = self::analyze($restrictUserId);
        $byId = [];
        foreach ($analysis['items'] as $item) {
            $byId[$item['id']] = $item;
        }

        $deleted = 0;
        $skipped = 0;
        $freedBytes = 0;

        foreach ($ids as $id) {
            if (!isset($byId[$id])) {
                $skipped++;
                continue;
            }
            $item = $byId[$id];
            if (!$allowDeleteInUse && $item['status'] === 'used') {
                $skipped++;
                continue;
            }

            $diskPath = AttachmentFile::diskPath($item['file']);
            if (is_file($diskPath)) {
                $freedBytes += (int)(filesize($diskPath) ?: 0);
                @unlink($diskPath);
            }
            AttachmentFile::delete($id);
            $deleted++;
        }

        return [
            'deleted_count' => $deleted,
            'skipped_count' => $skipped,
            'freed_bytes' => $freedBytes,
        ];
    }

    /**
     * Bulk delete all unused images.
     *
     * @param bool $includePastRevisions If true, delete both 'unused' and 'past_revision_only'.
     *                                   If false, delete only 'unused' (not referenced anywhere).
     * @param int|null $restrictUserId If set, only delete records owned by this user.
     */
    public static function deleteAllUnused(bool $includePastRevisions = true, ?int $restrictUserId = null): array
    {
        $analysis = self::analyze($restrictUserId);
        $targetIds = [];
        foreach ($analysis['items'] as $item) {
            if ($item['status'] === 'unused') {
                $targetIds[] = $item['id'];
            } elseif ($includePastRevisions && $item['status'] === 'past_revision_only') {
                $targetIds[] = $item['id'];
            }
        }
        return self::deleteByIds($targetIds, $restrictUserId, false);
    }

    /**
     * Safely delete untracked orphan image files on disk.
     *
     * @param string[] $filenames
     */
    public static function deleteOrphanFiles(array $filenames, bool $allowDeleteInUse = false): array
    {
        $analysis = self::analyze(null);
        $byName = [];
        foreach ($analysis['orphans'] as $o) {
            $byName[$o['file']] = $o;
        }

        $deleted = 0;
        $skipped = 0;
        $freedBytes = 0;

        foreach ($filenames as $rawName) {
            $name = basename((string)$rawName);
            if (!isset($byName[$name])) {
                $skipped++;
                continue;
            }
            $item = $byName[$name];
            if (!$allowDeleteInUse && $item['status'] === 'used') {
                $skipped++;
                continue;
            }
            $diskPath = AttachmentFile::diskPath($name);
            if (is_file($diskPath)) {
                $freedBytes += (int)(filesize($diskPath) ?: 0);
                if (@unlink($diskPath)) {
                    $deleted++;
                } else {
                    $skipped++;
                }
            }
        }

        return [
            'deleted_count' => $deleted,
            'skipped_count' => $skipped,
            'freed_bytes' => $freedBytes,
        ];
    }

    /**
     * Extract all uploaded attachment filenames referenced in a Markdown/HTML string.
     *
     * @return string[]
     */
    public static function extractFilenamesFromText(string $text): array
    {
        if ($text === '') {
            return [];
        }
        if (!preg_match_all('~/uploads/attachment_files/([A-Za-z0-9._-]+)~', $text, $matches)) {
            return [];
        }
        $names = [];
        foreach ($matches[1] as $raw) {
            $base = basename($raw);
            if ($base !== '' && preg_match('/\A[A-Za-z0-9._-]+\z/', $base)) {
                $names[$base] = true;
            }
        }
        return array_keys($names);
    }

    /**
     * Collect all uploaded attachment filenames referenced across all revisions of an article.
     *
     * @return string[]
     */
    public static function collectArticleImageFilenames(string $articleId): array
    {
        $rows = Database::fetchAll(
            'SELECT body FROM revisions WHERE article_id = ?',
            [$articleId]
        );
        $set = [];
        foreach ($rows as $row) {
            foreach (self::extractFilenamesFromText((string)($row['body'] ?? '')) as $name) {
                $set[$name] = true;
            }
        }
        return array_keys($set);
    }

    /**
     * Delete only those candidate filenames that are completely unreferenced anywhere in the DB
     * (neither current articles, drafts, comments, nor past revisions).
     *
     * @param string[] $filenames
     * @param int|null $restrictUserId If non-null, only delete DB records owned by this user.
     * @return array{deleted_count:int, skipped_count:int, freed_bytes:int}
     */
    public static function deleteUnusedByFilenames(array $filenames, ?int $restrictUserId = null): array
    {
        $wanted = [];
        foreach ($filenames as $raw) {
            $base = basename(trim((string)$raw));
            if ($base !== '' && preg_match('/\A[A-Za-z0-9._-]+\z/', $base)) {
                $wanted[$base] = true;
            }
        }
        if (empty($wanted)) {
            return ['deleted_count' => 0, 'skipped_count' => 0, 'freed_bytes' => 0];
        }

        $analysis = self::analyze($restrictUserId);
        $targetIds = [];
        foreach ($analysis['items'] as $item) {
            if (isset($wanted[$item['file']]) && $item['status'] === 'unused') {
                $targetIds[] = $item['id'];
            }
        }

        if (empty($targetIds)) {
            return ['deleted_count' => 0, 'skipped_count' => count($wanted), 'freed_bytes' => 0];
        }

        return self::deleteByIds($targetIds, $restrictUserId, false);
    }
}
