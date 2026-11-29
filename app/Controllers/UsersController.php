<?php
declare(strict_types=1);

namespace Potmum\Controllers;

use Potmum\Core\EncryptedAuthStore;
use Potmum\Core\Response;
use Potmum\Core\Session;
use Potmum\Models\Article;
use Potmum\Models\Comment;
use Potmum\Models\User;

class UsersController extends BaseController
{
    public function show(array $params): never
    {
        $this->enforcePrivateMode();
        $user = $this->findUserOrFail((string)($params['name'] ?? ''));
        $viewerId = $this->currentUser !== null ? (int)$this->currentUser['id'] : null;
        $pagination = Article::paginateByUser((int)$user['id'], $viewerId, 'show', $this->page());

        $this->render('users/show', [
            'pageTitle' => (string)$user['name'],
            'mode' => 'show',
            'user' => $user,
            'pagination' => $pagination,
            'articles' => $pagination['items'],
            'comments' => null,
            'baseUrl' => '/@' . rawurlencode((string)$user['name']),
        ]);
    }

    public function drafts(array $params): never
    {
        $this->requireLogin();
        $user = $this->findUserOrFail((string)($params['name'] ?? ''));
        if ((int)$this->currentUser['id'] !== (int)$user['id']) {
            $this->renderError(403, 'Forbidden');
        }
        $pagination = Article::paginateByUser((int)$user['id'], (int)$this->currentUser['id'], 'drafts', $this->page());

        $this->render('users/show', [
            'pageTitle' => $user['name'] . ' - 未公開の記事',
            'mode' => 'drafts',
            'user' => $user,
            'pagination' => $pagination,
            'articles' => $pagination['items'],
            'comments' => null,
            'baseUrl' => '/@' . rawurlencode((string)$user['name']) . '/drafts',
        ]);
    }

    public function stocks(array $params): never
    {
        $this->enforcePrivateMode();
        $user = $this->findUserOrFail((string)($params['name'] ?? ''));
        $viewerId = $this->currentUser !== null ? (int)$this->currentUser['id'] : null;
        $pagination = Article::paginateByUser((int)$user['id'], $viewerId, 'stocks', $this->page());

        $this->render('users/show', [
            'pageTitle' => $user['name'] . ' - ストック',
            'mode' => 'stock_articles',
            'user' => $user,
            'pagination' => $pagination,
            'articles' => $pagination['items'],
            'comments' => null,
            'baseUrl' => '/@' . rawurlencode((string)$user['name']) . '/stocks',
        ]);
    }

    public function comments(array $params): never
    {
        $this->enforcePrivateMode();
        $user = $this->findUserOrFail((string)($params['name'] ?? ''));
        $viewerId = $this->currentUser !== null ? (int)$this->currentUser['id'] : null;
        $pagination = Comment::paginateByUser((int)$user['id'], $viewerId, $this->page());

        $this->render('users/show', [
            'pageTitle' => $user['name'] . ' - コメント',
            'mode' => 'comments',
            'user' => $user,
            'pagination' => $pagination,
            'articles' => null,
            'comments' => $pagination['items'],
            'baseUrl' => '/@' . rawurlencode((string)$user['name']) . '/comments',
        ]);
    }

    public function redirectLegacy(array $params): never
    {
        $name = (string)($params['name'] ?? '');
        Response::redirect('/@' . rawurlencode($name), 301);
    }

    public function edit(): never
    {
        $this->requireLogin();
        $this->render('users/edit', [
            'pageTitle' => '登録情報の編集',
            'user' => $this->currentUser,
            'errors' => [],
        ]);
    }

    public function update(): never
    {
        $this->requireLogin();
        $input = (array)$this->request->input('user', []);
        $newName = trim((string)($input['name'] ?? $this->request->input('name', '')));
        $newEmail = trim((string)($input['email'] ?? $this->request->input('email', '')));
        $removeAvatar = ((int)$this->request->input('remove_avatar', 0)) !== 0;
        $oldName = (string)$this->currentUser['name'];
        $userId = (int)$this->currentUser['id'];

        $result = User::update($userId, $newName, $newEmail);
        if (!$result['ok']) {
            $this->render('users/edit', [
                'pageTitle' => '登録情報の編集',
                'user' => array_merge($this->currentUser, ['name' => $newName, 'email' => $newEmail]),
                'errors' => $result['errors'],
            ], 400);
        }

        // Sync username rename to encrypted auth file as well
        if ($oldName !== $newName) {
            try {
                $store = new EncryptedAuthStore();
                $store->renameUser($oldName, $newName);
            } catch (\Throwable $e) {
                User::update($userId, $oldName, (string)$this->currentUser['email']);
                $this->render('users/edit', [
                    'pageTitle' => '登録情報の編集',
                    'user' => array_merge($this->currentUser, ['name' => $newName, 'email' => $newEmail]),
                    'errors' => [$e->getMessage()],
                ], 400);
            }
            Session::set('user_name', $newName);
        }

        // Handle profile avatar upload or removal
        $avatarErrors = [];
        $avatarFile = $this->request->files['avatar'] ?? null;
        if (is_array($avatarFile) && ($avatarFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $up = User::uploadAvatar($userId, $avatarFile);
            if (!$up['ok']) {
                $avatarErrors[] = (string)($up['error'] ?? 'プロフィール画像のアップロードに失敗しました。');
            }
        } elseif ($removeAvatar) {
            User::removeAvatar($userId);
        }

        $this->currentUser = User::find($userId) ?? $result['user'];

        if (!empty($avatarErrors)) {
            $this->render('users/edit', [
                'pageTitle' => '登録情報の編集',
                'user' => $this->currentUser,
                'errors' => $avatarErrors,
            ], 400);
        }

        Session::flash('success', 'ユーザー情報を更新しました。');
        Response::redirect('/setting');
    }

    private function findUserOrFail(string $name): array
    {
        $user = User::findByName($name);
        if ($user === null) {
            $this->renderError(404, 'Not Found');
        }
        return $user;
    }
}
