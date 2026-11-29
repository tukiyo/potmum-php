<?php
declare(strict_types=1);

namespace Potmum\Controllers;

use Potmum\Core\Response;
use Potmum\Core\Session;
use Potmum\Models\Article;
use Potmum\Models\Tag;

class TagsController extends BaseController
{
    public function index(): never
    {
        $this->enforcePrivateMode();
        $tags = Tag::popular();
        $this->render('tags/index', [
            'pageTitle' => 'タグ一覧',
            'tags' => $tags,
        ]);
    }

    public function show(array $params): never
    {
        $this->enforcePrivateMode();
        $tag = Tag::findByContent((string)($params['id'] ?? ''));
        if ($tag === null) {
            $this->renderError(404, 'Not Found');
        }
        $viewerId = $this->currentUser !== null ? (int)$this->currentUser['id'] : null;
        $pagination = Article::paginateByTag((int)$tag['id'], $viewerId, 'newest', $this->page());

        $this->render('tags/show', [
            'pageTitle' => (string)$tag['name'],
            'mode' => 'newest',
            'tag' => $tag,
            'pagination' => $pagination,
            'articles' => $pagination['items'],
            'baseUrl' => '/tags/' . rawurlencode((string)$tag['content']),
        ]);
    }

    public function popular(array $params): never
    {
        $this->enforcePrivateMode();
        $tag = Tag::findByContent((string)($params['id'] ?? ''));
        if ($tag === null) {
            $this->renderError(404, 'Not Found');
        }
        $viewerId = $this->currentUser !== null ? (int)$this->currentUser['id'] : null;
        $pagination = Article::paginateByTag((int)$tag['id'], $viewerId, 'popular', $this->page());

        $this->render('tags/show', [
            'pageTitle' => (string)$tag['name'],
            'mode' => 'popular',
            'tag' => $tag,
            'pagination' => $pagination,
            'articles' => $pagination['items'],
            'baseUrl' => '/tags/' . rawurlencode((string)$tag['content']) . '/popular',
        ]);
    }

    public function edit(array $params): never
    {
        $this->requireLogin();
        $tag = Tag::findByContent((string)($params['id'] ?? ''));
        if ($tag === null) {
            $this->renderError(404, 'Not Found');
        }
        $this->render('tags/edit', [
            'pageTitle' => $tag['name'] . ' の編集',
            'tag' => $tag,
            'tagInput' => $tag,
            'errors' => [],
        ]);
    }

    public function update(array $params): never
    {
        $this->requireLogin();
        $tag = Tag::findByContent((string)($params['id'] ?? ''));
        if ($tag === null) {
            $this->renderError(404, 'Not Found');
        }

        $tagInput = (array)$this->request->input('tag', []);
        $name = (string)($tagInput['name'] ?? $this->request->input('name', ''));
        $isMenu = ((int)($tagInput['is_menu'] ?? $this->request->input('is_menu', 0))) !== 0;

        $result = Tag::update((int)$tag['id'], $name, $isMenu);
        if (!$result['ok']) {
            $this->render('tags/edit', [
                'pageTitle' => $tag['name'] . ' の編集',
                'tag' => $tag,
                'tagInput' => ['name' => $name, 'is_menu' => $isMenu ? 1 : 0],
                'errors' => $result['errors'],
            ], 400);
        }

        \Potmum\Services\SearchIndexService::reindexByTag((int)$tag['id']);

        Session::flash('success', 'タグ設定を更新しました。');
        Response::redirect('/tags/' . rawurlencode((string)$result['tag']['content']));
    }
}
