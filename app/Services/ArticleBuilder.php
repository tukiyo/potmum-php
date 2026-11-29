<?php
declare(strict_types=1);

namespace Potmum\Services;

use Potmum\Core\Config;
use Potmum\Core\Database;
use Potmum\Models\Article;
use Potmum\Models\Revision;

class ArticleBuilder
{
    public array $errors = [];

    /**
     * Create or update an article and its revision atomically.
     *
     * @return array|null The saved article row, or null on validation error.
     */
    public function save(?array $existingArticle, array $params): ?array
    {
        $title = (string)($params['title'] ?? '');
        $body = (string)($params['body'] ?? '');
        $note = (string)($params['note'] ?? '');
        $tagsText = (string)($params['tags_text'] ?? '');
        $publishTypeStr = (string)($params['publish_type'] ?? 'draft_item');
        $userId = (int)($params['user_id'] ?? 0);
        $isAutosave = !empty($params['autosave']);

        $wasPublished = $existingArticle !== null && !empty($existingArticle['published_at']);

        if ($isAutosave) {
            if ($wasPublished) {
                $this->errors = ['公開済み記事は自動保存の対象外です。'];
                return null;
            }
            $publishTypeStr = 'draft_item';
            $hasTitle = preg_match('/[^\s\p{Z}\n]/u', $title) === 1;
            $hasBody = preg_match('/[^\s\p{Z}\n]/u', $body) === 1;
            if (!$hasTitle && !$hasBody) {
                $this->errors = ['下書きが空のため自動保存をスキップしました。'];
                return null;
            }
            if (!$hasTitle) {
                $title = '無題の下書き';
            }
            $this->errors = [];
            if (mb_strlen($title, 'UTF-8') > 64) {
                $this->errors[] = 'タイトルは64文字以内で入力してください。';
            }
            if (mb_strlen($body, 'UTF-8') > 100000) {
                $this->errors[] = '本文は100,000文字以内で入力してください。';
            }
            if (mb_strlen($note, 'UTF-8') > 1000) {
                $this->errors[] = '変更メッセージは1,000文字以内で入力してください。';
            }
        } else {
            $this->errors = Revision::validate($title, $body, $note);
        }

        if ($userId <= 0) {
            $this->errors[] = 'ユーザー情報が不正です。';
        }
        if (!empty($this->errors)) {
            return null;
        }

        $publishType = Article::publishTypeFromString($publishTypeStr);
        $revisionType = in_array($publishType, [Article::PUBLISH_PRIVATE, Article::PUBLISH_PUBLIC], true)
            ? Revision::TYPE_PUBLISHED
            : Revision::TYPE_DRAFT;

        $now = Database::now();

        $articleId = Database::transaction(static function () use (
            $existingArticle,
            $userId,
            $title,
            $body,
            $note,
            $tagsText,
            $publishType,
            $revisionType,
            $now
        ): string {
            if ($existingArticle === null) {
                $articleId = Database::uuid();
                $publishedAt = $publishType !== Article::PUBLISH_DRAFT ? $now : null;
                Database::execute(
                    'INSERT INTO articles (id, user_id, title, newest_revision_id, view_count, stock_count, comment_count, like_count, publish_type, published_at, created_at, updated_at)
                     VALUES (?, ?, ?, NULL, 0, 0, 0, 0, ?, ?, ?, ?)',
                    [$articleId, $userId, $title, $publishType, $publishedAt, $now, $now]
                );
                $draftRev = null;
            } else {
                $articleId = (string)$existingArticle['id'];
                $publishedAt = !empty($existingArticle['published_at'])
                    ? (string)$existingArticle['published_at']
                    : ($publishType !== Article::PUBLISH_DRAFT ? $now : null);
                Database::execute(
                    'UPDATE articles SET title = ?, publish_type = ?, published_at = ?, updated_at = ? WHERE id = ?',
                    [$title, $publishType, $publishedAt, $now, $articleId]
                );
                $draftRev = Revision::findLatestDraft($articleId);
            }

            $revData = [
                'article_id' => $articleId,
                'user_id' => $userId,
                'title' => $title,
                'tags_text' => $tagsText,
                'body' => $body,
                'note' => $note,
                'revision_type' => $revisionType,
                'published_at' => $now,
            ];

            if ($draftRev !== null) {
                $revId = (int)$draftRev['id'];
                Revision::update($revId, $revData);
            } else {
                $revId = Revision::create($revData);
            }

            Database::execute(
                'UPDATE articles SET newest_revision_id = ?, updated_at = ? WHERE id = ?',
                [$revId, $now, $articleId]
            );

            Article::syncTags($articleId, $tagsText);

            return $articleId;
        });

        SearchIndexService::indexArticle($articleId);

        return Article::find($articleId);
    }
}
