<?php
declare(strict_types=1);

namespace Potmum\Controllers;

use Potmum\Core\Diff;
use Potmum\Core\Markdown;
use Potmum\Models\Article;
use Potmum\Models\Revision;
use Potmum\Models\User;

class RevisionsController extends BaseController
{
    public function index(array $params): never
    {
        $this->enforcePrivateMode();
        [$user, $article] = $this->findUserAndArticle($params);
        $revisions = Revision::publishedForArticle((string)$article['id']);

        $this->render('revisions/index', [
            'pageTitle' => $article['title'] . ' の編集履歴',
            'article' => $article,
            'author' => $user,
            'revisions' => $revisions,
        ]);
    }

    public function show(array $params): never
    {
        $this->enforcePrivateMode();
        [$user, $article] = $this->findUserAndArticle($params);
        $revision = $this->findRevision($article, (int)($params['rev_id'] ?? 0));
        $prev = Revision::prevRevision($revision);

        $diff = [
            'title' => Diff::html((string)($prev['title'] ?? ''), (string)$revision['title']),
            'tags' => Diff::html((string)($prev['tags_text'] ?? ''), (string)$revision['tags_text']),
            'body' => Diff::html((string)($prev['body'] ?? ''), (string)$revision['body']),
        ];

        $this->render('revisions/show', [
            'pageTitle' => $article['title'] . ' の編集履歴 (diff)',
            'mode' => 'show',
            'article' => $article,
            'author' => $user,
            'revision' => $revision,
            'diff' => $diff,
            'markdownHtml' => '',
        ]);
    }

    public function preview(array $params): never
    {
        $this->enforcePrivateMode();
        [$user, $article] = $this->findUserAndArticle($params);
        $revision = $this->findRevision($article, (int)($params['rev_id'] ?? 0));

        $this->render('revisions/show', [
            'pageTitle' => $article['title'] . ' の編集履歴 (プレビュー)',
            'mode' => 'preview',
            'article' => $article,
            'author' => $user,
            'revision' => $revision,
            'diff' => null,
            'markdownHtml' => Markdown::toHtml((string)$revision['body']),
        ]);
    }

    private function findUserAndArticle(array $params): array
    {
        $user = User::findByName((string)($params['name'] ?? ''));
        if ($user === null) {
            $this->renderError(404, 'Not Found');
        }
        $article = Article::findByUserAndId((int)$user['id'], (string)($params['article_id'] ?? ''));
        if ($article === null) {
            $this->renderError(404, 'Not Found');
        }
        if ((int)$article['publish_type'] === Article::PUBLISH_DRAFT && ($this->currentUser === null || (int)$this->currentUser['id'] !== (int)$user['id'])) {
            $this->renderError(403, 'Forbidden');
        }
        return [$user, $article];
    }

    private function findRevision(array $article, int $revId): array
    {
        $revision = Revision::find($revId);
        if ($revision === null || (string)$revision['article_id'] !== (string)$article['id']) {
            $this->renderError(404, 'Not Found');
        }
        return $revision;
    }
}
