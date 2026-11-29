<?php
declare(strict_types=1);

namespace Potmum\Controllers;

use Potmum\Core\Config;
use Potmum\Core\Database;
use Potmum\Core\SecurityGuard;
use Potmum\Models\Article;
use Potmum\Models\Revision;
use Potmum\Models\User;

class HistoryController extends BaseController
{
    private const PER_PAGE = 30;

    public function index(): never
    {
        $this->requireLogin();

        $tab = (string)$this->request->query('tab', 'all');
        if (!in_array($tab, ['all', 'edits', 'logins'], true)) {
            $tab = 'all';
        }
        $page = max(1, (int)$this->request->query('page', 1));

        $currentUserId = (int)$this->currentUser['id'];
        $currentUserName = (string)$this->currentUser['name'];
        $isAdmin = $this->isAdmin;

        $edits = $this->fetchEditHistory($currentUserId, $isAdmin, 300);
        $logins = $this->fetchLoginHistory($currentUserName, $isAdmin, 300);

        $loginSuccessCount = 0;
        $loginFailCount = 0;
        foreach ($logins as $l) {
            if ($l['event_type'] === 'login_success') {
                $loginSuccessCount++;
            } else {
                $loginFailCount++;
            }
        }

        if ($tab === 'edits') {
            $items = $edits;
        } elseif ($tab === 'logins') {
            $items = $logins;
        } else {
            $items = array_merge($edits, $logins);
            usort($items, static fn(array $a, array $b): int => strcmp($b['occurred_at'], $a['occurred_at']));
        }

        $total = count($items);
        $totalPages = max(1, (int)ceil($total / self::PER_PAGE));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * self::PER_PAGE;
        $pagedItems = array_slice($items, $offset, self::PER_PAGE);

        $this->render('users/history', [
            'pageTitle' => 'ログイン・編集履歴',
            'tab' => $tab,
            'items' => $pagedItems,
            'counts' => [
                'all' => count($edits) + count($logins),
                'edits' => count($edits),
                'logins' => count($logins),
                'login_success' => $loginSuccessCount,
                'login_fail' => $loginFailCount,
            ],
            'pagination' => [
                'page' => $page,
                'total_pages' => $totalPages,
                'total' => $total,
            ],
        ]);
    }

    /**
     * @return array<int, array>
     */
    private function fetchEditHistory(int $currentUserId, bool $isAdmin, int $limit): array
    {
        User::ensureAvatarColumn();
        // Public published edits + own edits (private/draft articles of other users are never exposed)
        $sql = 'SELECT r.id AS rev_id, r.article_id, r.title AS rev_title, r.revision_type,
                       COALESCE(r.published_at, r.updated_at, r.created_at) AS occurred_at,
                       u.name AS editor_name, u.avatar AS editor_avatar,
                       a.title AS article_title, a.publish_type, a.published_at AS article_published_at,
                       au.name AS owner_name
                FROM revisions r
                INNER JOIN articles a ON a.id = r.article_id
                INNER JOIN users u ON u.id = r.user_id
                INNER JOIN users au ON au.id = a.user_id
                WHERE (a.publish_type = ? AND r.revision_type = ?)
                   OR a.user_id = ?
                ORDER BY occurred_at DESC, r.id DESC
                LIMIT ' . (int)$limit;

        $rows = Database::fetchAll($sql, [Article::PUBLISH_PUBLIC, Revision::TYPE_PUBLISHED, $currentUserId]);

        $out = [];
        foreach ($rows as $row) {
            $ownerName = (string)$row['owner_name'];
            $articleId = (string)$row['article_id'];
            $revId = (int)$row['rev_id'];
            $isDraft = (int)$row['revision_type'] === Revision::TYPE_DRAFT || empty($row['article_published_at']);
            $isPrivate = (int)$row['publish_type'] === Article::PUBLISH_PRIVATE;

            $articleUrl = Config::url('/@' . rawurlencode($ownerName) . '/items/' . rawurlencode($articleId));
            $out[] = [
                'kind' => 'edit',
                'event_type' => $isDraft ? 'edit_draft' : ($isPrivate ? 'edit_private' : 'edit_public'),
                'occurred_at' => (string)$row['occurred_at'],
                'username' => (string)$row['editor_name'],
                'avatar' => (string)($row['editor_avatar'] ?? ''),
                'title' => (string)($row['rev_title'] !== '' ? $row['rev_title'] : $row['article_title']),
                'article_url' => $isDraft ? $articleUrl . '/edit' : $articleUrl,
                'diff_url' => $isDraft ? '' : ($articleUrl . '/revisions/' . $revId),
                'is_draft' => $isDraft,
                'is_private' => $isPrivate,
                'ip_address' => '',
                'detail' => '',
            ];
        }
        return $out;
    }

    /**
     * @return array<int, array>
     */
    private function fetchLoginHistory(string $currentUserName, bool $isAdmin, int $limit): array
    {
        SecurityGuard::ensureTables();
        $events = ['login_success', 'login_failed', 'login_locked', '2fa_failed', '2fa_locked'];
        $in = implode(',', array_fill(0, count($events), '?'));

        if ($isAdmin) {
            $rows = Database::fetchAll(
                "SELECT event_type, username, ip_address, detail, created_at
                 FROM security_audit_logs
                 WHERE event_type IN ({$in})
                 ORDER BY id DESC
                 LIMIT " . (int)$limit,
                $events
            );
        } else {
            $params = array_merge($events, [$currentUserName]);
            $rows = Database::fetchAll(
                "SELECT event_type, username, ip_address, detail, created_at
                 FROM security_audit_logs
                 WHERE event_type IN ({$in}) AND username = ?
                 ORDER BY id DESC
                 LIMIT " . (int)$limit,
                $params
            );
        }

        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'kind' => 'login',
                'event_type' => (string)$row['event_type'],
                'occurred_at' => (string)$row['created_at'],
                'username' => (string)($row['username'] ?? ''),
                'avatar' => '',
                'title' => '',
                'article_url' => '',
                'diff_url' => '',
                'is_draft' => false,
                'is_private' => false,
                'ip_address' => (string)($row['ip_address'] ?? ''),
                'detail' => (string)($row['detail'] ?? ''),
            ];
        }
        return $out;
    }
}
