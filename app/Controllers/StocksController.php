<?php
declare(strict_types=1);

namespace Potmum\Controllers;

use Potmum\Core\Response;
use Potmum\Models\Article;
use Potmum\Models\Stock;

class StocksController extends BaseController
{
    public function show(array $params): never
    {
        $this->requireLogin();
        $article = Article::find((string)($params['article_id'] ?? ''));
        if ($article === null) {
            $this->renderError(404, 'Not Found');
        }
        $stocked = Stock::exists((int)$this->currentUser['id'], (string)$article['id']);
        Response::json([
            'article_id' => (string)$article['id'],
            'stocked' => $stocked,
        ]);
    }

    public function create(array $params): never
    {
        $this->requireLogin();
        $article = Article::find((string)($params['article_id'] ?? ''));
        if ($article === null) {
            $this->renderError(404, 'Not Found');
        }
        Stock::add((int)$this->currentUser['id'], (string)$article['id']);
        Response::json([
            'article_id' => (string)$article['id'],
            'stocked' => true,
        ]);
    }

    public function destroy(array $params): never
    {
        $this->requireLogin();
        $article = Article::find((string)($params['article_id'] ?? ''));
        if ($article === null) {
            $this->renderError(404, 'Not Found');
        }
        Stock::remove((int)$this->currentUser['id'], (string)$article['id']);
        if ($this->request->isJson()) {
            Response::json([
                'article_id' => (string)$article['id'],
                'stocked' => false,
            ]);
        }
        Response::noContent();
    }
}
