<?php
declare(strict_types=1);

namespace Potmum\Controllers;

use Potmum\Core\Response;
use Potmum\Models\Article;
use Potmum\Models\Like;
use Potmum\Models\User;

class LikesController extends BaseController
{
    public function create(array $params): never
    {
        $this->requireLogin();
        $article = $this->findArticle($params);
        Like::add((int)$this->currentUser['id'], (string)$article['id']);
        $updated = Article::find((string)$article['id']);
        Response::json([
            'article_id' => (string)$article['id'],
            'liked' => true,
            'like_count' => (int)($updated['like_count'] ?? 0),
        ]);
    }

    public function destroy(array $params): never
    {
        $this->requireLogin();
        $article = $this->findArticle($params);
        Like::remove((int)$this->currentUser['id'], (string)$article['id']);
        $updated = Article::find((string)$article['id']);
        if ($this->request->isJson()) {
            Response::json([
                'article_id' => (string)$article['id'],
                'liked' => false,
                'like_count' => (int)($updated['like_count'] ?? 0),
            ]);
        }
        Response::noContent();
    }

    private function findArticle(array $params): array
    {
        $user = User::findByName((string)($params['name'] ?? ''));
        if ($user === null) {
            $this->renderError(404, 'Not Found');
        }
        $article = Article::findByUserAndId((int)$user['id'], (string)($params['article_id'] ?? ''));
        if ($article === null) {
            $this->renderError(404, 'Not Found');
        }
        return $article;
    }
}
