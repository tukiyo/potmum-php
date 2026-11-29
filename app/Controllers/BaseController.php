<?php
declare(strict_types=1);

namespace Potmum\Controllers;

use Potmum\Core\Config;
use Potmum\Core\EncryptedAuthStore;
use Potmum\Core\Request;
use Potmum\Core\Response;
use Potmum\Core\Session;
use Potmum\Core\View;
use Potmum\Models\Tag;
use Potmum\Models\User;

class BaseController
{
    protected Request $request;
    protected ?array $currentUser = null;
    protected bool $isAdmin = false;

    public function __construct(Request $request)
    {
        $this->request = $request;
        $this->resolveCurrentUser();

        if ($this->request->isWriteMethod()) {
            $this->verifyCsrf();
        }

        // Enforce 2FA setup if admin set totp_mode = required and user has not configured 2FA yet
        if (
            $this->currentUser !== null &&
            Session::get('totp_setup_required', false) === true &&
            Config::totpMode() === 'required' &&
            !str_starts_with($this->request->path, '/setting/2fa') &&
            $this->request->path !== '/logout' &&
            $this->request->path !== '/session'
        ) {
            Response::redirect('/setting/2fa');
        }
    }

    protected function resolveCurrentUser(): void
    {
        $userId = Session::get('user_id');
        if ($userId !== null) {
            $user = User::find((int)$userId);
            $sessionName = Session::get('user_name');
            if ($user === null || ($sessionName !== null && (string)$user['name'] !== (string)$sessionName)) {
                Session::remove('user_id');
                Session::remove('user_name');
                Session::remove('user_role');
            } else {
                $this->currentUser = $user;
                $this->isAdmin = Session::get('user_role') === 'admin';
                return;
            }
        }

        // Optional: auto-login from Apache Basic Auth username if explicitly enabled
        if ((bool)Config::get('auth.auto_login_from_basic_auth', false)) {
            $basicUser = $this->request->basicAuthUser();
            if ($basicUser !== null && $basicUser !== '') {
                try {
                    $store = new EncryptedAuthStore();
                    $entry = $store->getUser($basicUser);
                    if ($entry !== null) {
                        $user = User::findOrCreateByName($entry['name'], $entry['email']);
                        Session::set('user_id', (int)$user['id']);
                        Session::set('user_name', (string)$user['name']);
                        Session::set('user_role', $entry['role']);
                        $this->currentUser = $user;
                        $this->isAdmin = $entry['role'] === 'admin';
                    }
                } catch (\Throwable $e) {
                    // Ignore if encrypted store is not configured yet
                }
            }
        }
    }

    protected function enforcePrivateMode(): void
    {
        if (Config::isPrivateMode() && $this->currentUser === null) {
            if ($this->request->isJson()) {
                Response::json([], 401, 'ログインしてください');
            }
            $returnTo = (string)($_SERVER['REQUEST_URI'] ?? '/');
            Session::set('return_to', $returnTo);
            Response::redirect('/login');
        }
    }

    protected function requireLogin(): void
    {
        if ($this->currentUser === null) {
            if ($this->request->isJson()) {
                Response::json([], 401, 'ログインしてください');
            }
            $returnTo = (string)($_SERVER['REQUEST_URI'] ?? '/');
            Session::set('return_to', $returnTo);
            Session::flash('warning', 'ログインしてください。');
            Response::redirect('/login');
        }
    }

    protected function requireAdmin(): void
    {
        $this->requireLogin();
        if (!$this->isAdmin) {
            $this->renderError(403, '管理者権限が必要です');
        }
    }

    protected function verifyCsrf(): void
    {
        if (!Session::verifyCsrf($this->request->csrfToken())) {
            \Potmum\Core\SecurityGuard::logEvent(
                'csrf_failed',
                (string)($this->currentUser['name'] ?? ''),
                $this->request->method . ' ' . $this->request->path
            );
            $this->renderError(403, '不正なリクエストです（CSRFトークン不一致）');
        }
    }

    protected function page(): int
    {
        return max(1, (int)$this->request->query('page', 1));
    }

    protected function render(string $template, array $vars = [], int $status = 200, ?string $layout = 'layouts/application'): never
    {
        try {
            $menuTags = Tag::menu();
        } catch (\Throwable) {
            $menuTags = [];
        }
        $defaults = [
            'currentUser' => $this->currentUser,
            'isAdmin' => $this->isAdmin,
            'csrfToken' => Session::csrfToken(),
            'flashes' => Session::consumeFlashes(),
            'searchWord' => (string)$this->request->query('q', ''),
            'menuTags' => $menuTags,
            'fullMode' => false,
            'pageTitle' => '',
        ];
        $html = View::render($template, array_merge($defaults, $vars), $layout);
        Response::html($html, $status);
    }

    public function renderError(int $status, string $message = ''): never
    {
        if ($this->request->isJson()) {
            Response::json([], $status, $message);
        }
        $this->render('errors/common', [
            'status' => $status,
            'message' => $message,
            'pageTitle' => $message,
        ], $status);
    }
}
