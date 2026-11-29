<?php
declare(strict_types=1);

namespace Potmum\Controllers;

use Potmum\Core\Config;
use Potmum\Core\Markdown;
use Potmum\Core\Response;
use Potmum\Core\Session;
use Potmum\Models\Article;
use Potmum\Models\Comment;
use Potmum\Models\User;
use Potmum\Services\NotificationService;

class CommentsController extends BaseController
{
    public function create(array $params): never
    {
        $this->requireLogin();
        if (!Config::commentsEnabled()) {
            Response::json([], 403, 'コメント機能は無効になっています。');
        }
        $user = User::findByName((string)($params['name'] ?? ''));
        if ($user === null) {
            $this->renderError(404, 'Not Found');
        }
        $article = Article::findByUserAndId((int)$user['id'], (string)($params['article_id'] ?? ''));
        if ($article === null) {
            $this->renderError(404, 'Not Found');
        }

        $body = (string)$this->request->input('body', '');
        $errors = Comment::validate($body);
        if (!empty($errors)) {
            Response::json(['message' => implode(', ', $errors)], 400, implode(', ', $errors));
        }

        $comment = Comment::create((string)$article['id'], (int)$this->currentUser['id'], $body);
        $url = Config::url('/@' . rawurlencode($user['name']) . '/items/' . rawurlencode($article['id'])) . '#comment-' . $comment['id'];

        $articleForNotify = $article;
        $articleForNotify['user_name'] = (string)$user['name'];
        NotificationService::notifyCommentCreated(
            $articleForNotify,
            $comment,
            (string)$this->currentUser['name'],
            (int)$this->currentUser['id']
        );

        Response::json([
            'id' => (int)$comment['id'],
            'body' => (string)$comment['body'],
            'markdown_html' => Markdown::toHtml((string)$comment['body']),
            'url' => $url,
        ], 201);
    }

    public function preview(): never
    {
        $this->requireLogin();
        if (!Config::commentsEnabled()) {
            Response::json([], 403, 'コメント機能は無効になっています。');
        }
        $body = (string)$this->request->input('body', '');
        if ($body === '') {
            Response::json(['markdown_html' => '']);
        }
        $errors = Comment::validate($body);
        if (!empty($errors)) {
            Response::json([], 400, implode(', ', $errors));
        }
        Response::json(['markdown_html' => Markdown::toHtml($body)]);
    }

    public function destroy(array $params): never
    {
        $this->requireLogin();
        $comment = Comment::find((int)($params['id'] ?? 0));
        if ($comment === null) {
            $this->renderError(404, 'Not Found');
        }
        if ((int)$comment['user_id'] !== (int)$this->currentUser['id']) {
            $this->renderError(403, 'Forbidden');
        }

        Comment::delete((int)$comment['id'], (string)$comment['article_id']);

        if ($this->request->isJson()) {
            Response::json([], 200);
        }
        Session::flash('success', 'コメントを削除しました。');
        Response::redirect('/@' . rawurlencode((string)$comment['article_user_name']) . '/items/' . rawurlencode((string)$comment['article_id']));
    }
}
