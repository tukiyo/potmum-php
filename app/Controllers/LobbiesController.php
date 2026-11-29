<?php
declare(strict_types=1);

namespace Potmum\Controllers;

use Potmum\Core\Response;
use Potmum\Models\Article;
use Potmum\Models\Comment;
use Potmum\Services\SearchArticleService;

class LobbiesController extends BaseController
{
    public function root(): never
    {
        $this->newest();
    }

    public function newest(): never
    {
        $this->enforcePrivateMode();
        $pagination = Article::paginatePublic($this->page(), 'newest');
        $this->render('lobbies/root', [
            'mode' => 'newest',
            'pagination' => $pagination,
            'articles' => $pagination['items'],
            'comments' => null,
            'baseUrl' => '/newest',
        ]);
    }

    public function popular(): never
    {
        $this->enforcePrivateMode();
        $pagination = Article::paginatePublic($this->page(), 'popular');
        $this->render('lobbies/root', [
            'mode' => 'popular',
            'pagination' => $pagination,
            'articles' => $pagination['items'],
            'comments' => null,
            'baseUrl' => '/popular',
        ]);
    }

    public function comments(): never
    {
        $this->enforcePrivateMode();
        if (!Config::commentsEnabled()) {
            Response::redirect('/newest');
        }
        $viewerId = $this->currentUser !== null ? (int)$this->currentUser['id'] : null;
        $pagination = Comment::paginateRecent($viewerId, $this->page());
        $this->render('lobbies/root', [
            'mode' => 'comments',
            'pagination' => $pagination,
            'articles' => null,
            'comments' => $pagination['items'],
            'baseUrl' => '/comments',
        ]);
    }

    public function search(): never
    {
        $this->enforcePrivateMode();
        $viewerId = $this->currentUser !== null ? (int)$this->currentUser['id'] : null;
        $q = (string)$this->request->query('q', '');
        $sort = (string)$this->request->query('sort', 'relevance');
        $result = SearchArticleService::search($viewerId, $q, $this->page(), 20, $sort);

        $this->render('lobbies/search', [
            'pageTitle' => ($result['query'] !== '' ? $result['query'] . ' の検索結果' : '記事検索'),
            'searchResult' => $result,
            'searchWord' => $result['query'],
            'baseUrl' => '/search?q=' . rawurlencode($result['query']) . '&sort=' . rawurlencode($result['sort']),
        ]);
    }

    public function redirector(): never
    {
        $this->enforcePrivateMode();
        $url = substr(trim((string)$this->request->query('url', '')), 0, 2048);
        if (!preg_match('#\Ahttps?://.+#i', $url)) {
            $this->renderError(400, 'Bad Request');
        }
        $this->render('lobbies/redirector', [
            'pageTitle' => '外部サイトへ移動',
            'url' => $url,
        ]);
    }
}
