<?php
declare(strict_types=1);

namespace Potmum\Controllers;

use Potmum\Core\Config;
use Potmum\Core\EncryptedAuthStore;
use Potmum\Core\QrCode;
use Potmum\Core\Response;
use Potmum\Core\SecurityGuard;
use Potmum\Core\Session;
use Potmum\Core\Totp;
use Potmum\Models\TrustedDevice;
use Potmum\Models\User;

class AuthController extends BaseController
{
    public function loginForm(): never
    {
        if ($this->currentUser !== null) {
            Response::redirect('/');
        }

        $storeReady = true;
        $storeError = '';
        $hasUsers = false;
        try {
            $store = new EncryptedAuthStore();
            $hasUsers = count($store->loadUsers()) > 0;
        } catch (\Throwable $e) {
            $storeReady = false;
            $storeError = $e->getMessage();
        }

        $this->render('auth/login', [
            'pageTitle' => 'ログイン',
            'username' => '',
            'error' => '',
            'storeReady' => $storeReady,
            'storeError' => $storeError,
            'hasUsers' => $hasUsers,
        ]);
    }

    public function login(): never
    {
        $username = trim((string)$this->request->input('username', ''));
        $password = (string)$this->request->input('password', '');
        $ip = SecurityGuard::clientIp();

        // Check brute-force lockouts (by IP and by username)
        $lockIp = SecurityGuard::remainingLockSeconds('login_ip', $ip);
        $lockUser = $username !== '' ? SecurityGuard::remainingLockSeconds('login_user', $username) : 0;
        $lockSec = max($lockIp, $lockUser);
        if ($lockSec > 0) {
            $mins = max(1, (int)ceil($lockSec / 60));
            SecurityGuard::logEvent('login_locked', $username, "ロック中のログイン試行 (残り約{$mins}分)");
            $this->render('auth/login', [
                'pageTitle' => 'ログイン',
                'username' => $username,
                'error' => "ログイン失敗が続いたため一時的にロックされています。約 {$mins} 分後に再度お試しください。",
                'storeReady' => true,
                'storeError' => '',
                'hasUsers' => true,
            ], 429);
        }

        try {
            $store = new EncryptedAuthStore();
            $verified = $store->verify($username, $password);
        } catch (\Throwable $e) {
            $this->render('auth/login', [
                'pageTitle' => 'ログイン',
                'username' => $username,
                'error' => $e->getMessage(),
                'storeReady' => false,
                'storeError' => $e->getMessage(),
                'hasUsers' => false,
            ], 500);
        }

        if ($verified === null) {
            $l1 = SecurityGuard::recordFailure('login_ip', $ip, SecurityGuard::MAX_LOGIN_ATTEMPTS);
            $l2 = $username !== '' ? SecurityGuard::recordFailure('login_user', $username, SecurityGuard::MAX_LOGIN_ATTEMPTS) : 0;
            SecurityGuard::logEvent('login_failed', $username, ($l1 > 0 || $l2 > 0) ? '連続失敗により15分ロック' : 'パスワード不一致');

            $msg = ($l1 > 0 || $l2 > 0)
                ? 'ログイン失敗が規定回数に達したため、15分間ロックされました。'
                : 'ユーザー名またはパスワードが正しくありません。';

            $this->render('auth/login', [
                'pageTitle' => 'ログイン',
                'username' => $username,
                'error' => $msg,
                'storeReady' => true,
                'storeError' => '',
                'hasUsers' => true,
            ], ($l1 > 0 || $l2 > 0) ? 429 : 401);
        }

        SecurityGuard::clearFailures('login_ip', $ip);
        SecurityGuard::clearFailures('login_user', $username);

        $user = User::findOrCreateByName($verified['name'], $verified['email']);
        $totpMode = Config::totpMode();

        // Check if 2FA verification is needed
        if ($totpMode !== 'disabled' && !empty($verified['totp_enabled'])) {
            if (!TrustedDevice::isCurrentBrowserTrusted((int)$user['id'])) {
                Session::regenerate();
                Session::set('pending_2fa', [
                    'user_id' => (int)$user['id'],
                    'user_name' => (string)$user['name'],
                    'user_role' => (string)$verified['role'],
                    'expires_at' => time() + 300,
                ]);
                Response::redirect('/login/2fa');
            }
        }

        $this->completeLogin($user, (string)$verified['role'], !empty($verified['totp_enabled']));
    }

    public function twoFactorForm(): never
    {
        if ($this->currentUser !== null) {
            Response::redirect('/');
        }
        $pending = $this->getValidPending2fa();
        if ($pending === null) {
            Session::flash('warning', 'ログインセッションの有効期限が切れました。再度ログインしてください。');
            Response::redirect('/login');
        }

        $this->render('auth/two_factor', [
            'pageTitle' => '2要素認証',
            'username' => (string)$pending['user_name'],
            'trustDays' => Config::totpTrustDays(),
            'error' => '',
        ]);
    }

    public function verifyTwoFactor(): never
    {
        if ($this->currentUser !== null) {
            Response::redirect('/');
        }
        $pending = $this->getValidPending2fa();
        if ($pending === null) {
            Session::flash('warning', 'ログインセッションの有効期限が切れました。再度ログインしてください。');
            Response::redirect('/login');
        }

        $code = trim((string)$this->request->input('code', ''));
        $remember = ((int)$this->request->input('remember_device', 0)) !== 0;
        $pendingUser = (string)$pending['user_name'];
        $ip = SecurityGuard::clientIp();

        $lockSec = max(
            SecurityGuard::remainingLockSeconds('2fa_ip', $ip),
            SecurityGuard::remainingLockSeconds('2fa_user', $pendingUser)
        );
        if ($lockSec > 0) {
            Session::remove('pending_2fa');
            SecurityGuard::logEvent('2fa_locked', $pendingUser, 'ロック中の2FA試行');
            Session::flash('danger', '2要素認証の失敗が続いたため一時的にロックされています。しばらくしてから再度ログインしてください。');
            Response::redirect('/login');
        }

        $store = new EncryptedAuthStore();
        $secret = $store->getTotpSecret($pendingUser);
        if ($secret === null || !Totp::verify($secret, $code, 1)) {
            $l1 = SecurityGuard::recordFailure('2fa_ip', $ip, SecurityGuard::MAX_2FA_ATTEMPTS);
            $l2 = SecurityGuard::recordFailure('2fa_user', $pendingUser, SecurityGuard::MAX_2FA_ATTEMPTS);
            SecurityGuard::logEvent('2fa_failed', $pendingUser, ($l1 > 0 || $l2 > 0) ? '2FA連続失敗により15分ロック' : 'コード不一致');
            if ($l1 > 0 || $l2 > 0) {
                Session::remove('pending_2fa');
                Session::flash('danger', '2要素認証の失敗が規定回数に達したため、15分間ロックされました。');
                Response::redirect('/login');
            }
            $this->render('auth/two_factor', [
                'pageTitle' => '2要素認証',
                'username' => $pendingUser,
                'trustDays' => Config::totpTrustDays(),
                'error' => '認証コードが正しくありません。Google Authenticator の最新の6桁コードを入力してください。',
            ], 401);
        }

        SecurityGuard::clearFailures('2fa_ip', $ip);
        SecurityGuard::clearFailures('2fa_user', $pendingUser);

        $user = User::find((int)$pending['user_id']);
        if ($user === null) {
            Session::remove('pending_2fa');
            Response::redirect('/login');
        }

        if ($remember) {
            TrustedDevice::trustCurrentBrowser((int)$user['id'], Config::totpTrustDays());
        }

        Session::remove('pending_2fa');
        $this->completeLogin($user, (string)$pending['user_role'], true);
    }

    public function logout(): never
    {
        Session::clear();
        Session::flash('success', 'ログアウトしました。');
        Response::redirect(Config::isPrivateMode() ? '/login' : '/');
    }

    public function passwordForm(): never
    {
        $this->requireLogin();
        $this->render('users/password', [
            'pageTitle' => 'パスワード変更',
            'errors' => [],
        ]);
    }

    public function updatePassword(): never
    {
        $this->requireLogin();
        $currentPassword = (string)$this->request->input('current_password', '');
        $newPassword = (string)$this->request->input('new_password', '');
        $confirmPassword = (string)$this->request->input('confirm_password', '');

        $errors = [];
        try {
            $store = new EncryptedAuthStore();
            if ($store->verify((string)$this->currentUser['name'], $currentPassword) === null) {
                $errors[] = '現在のパスワードが正しくありません。';
            }
            if (strlen($newPassword) < 6) {
                $errors[] = '新しいパスワードは6文字以上で入力してください。';
            }
            if ($newPassword !== $confirmPassword) {
                $errors[] = '新しいパスワード（確認）が一致しません。';
            }

            if (empty($errors)) {
                $store->updatePassword((string)$this->currentUser['name'], $newPassword);
                TrustedDevice::revokeAllForUser((int)$this->currentUser['id']);
                SecurityGuard::logEvent('password_changed', (string)$this->currentUser['name'], 'パスワード変更');
                Session::flash('success', 'パスワードを更新しました（暗号化認証ファイルを更新済み）。');
                Response::redirect('/setting/password');
            }
        } catch (\Throwable $e) {
            $errors[] = $e->getMessage();
        }

        $this->render('users/password', [
            'pageTitle' => 'パスワード変更',
            'errors' => $errors,
        ], 400);
    }

    public function twoFactorSettings(): never
    {
        $this->requireLogin();
        $totpMode = Config::totpMode();
        $store = new EncryptedAuthStore();
        $enabled = $store->hasTotpEnabled((string)$this->currentUser['name']);
        $trustDays = Config::totpTrustDays();
        $trustedCount = TrustedDevice::countForUser((int)$this->currentUser['id']);
        $currentTrusted = TrustedDevice::isCurrentBrowserTrusted((int)$this->currentUser['id']);

        $pendingSecret = '';
        $qrSvg = '';
        $formattedSecret = '';

        if (!$enabled && $totpMode !== 'disabled') {
            $pendingSecret = (string)Session::get('pending_totp_secret', '');
            if ($pendingSecret === '') {
                $pendingSecret = Totp::generateSecret();
                Session::set('pending_totp_secret', $pendingSecret);
            }
            $issuer = Config::siteTitle() !== '' ? Config::siteTitle() : 'Potmum';
            $uri = Totp::buildOtpAuthUri($pendingSecret, (string)$this->currentUser['name'], $issuer);
            $qrSvg = QrCode::svg($uri, 210);
            $formattedSecret = Totp::formatSecret($pendingSecret);
        }

        $this->render('users/two_factor', [
            'pageTitle' => '2要素認証（Google Authenticator）',
            'totpMode' => $totpMode,
            'enabled' => $enabled,
            'trustDays' => $trustDays,
            'trustedCount' => $trustedCount,
            'currentTrusted' => $currentTrusted,
            'qrSvg' => $qrSvg,
            'formattedSecret' => $formattedSecret,
            'errors' => [],
        ]);
    }

    public function enableTwoFactor(): never
    {
        $this->requireLogin();
        if (Config::totpMode() === 'disabled') {
            Session::flash('warning', '管理者設定により2要素認証は無効化されています。');
            Response::redirect('/setting/2fa');
        }

        $secret = (string)Session::get('pending_totp_secret', '');
        $code = trim((string)$this->request->input('code', ''));
        $remember = ((int)$this->request->input('remember_device', 1)) !== 0;

        if ($secret === '') {
            Session::flash('warning', 'セットアップ情報がリセットされました。もう一度QRコードを読み取ってください。');
            Response::redirect('/setting/2fa');
        }

        if (!Totp::verify($secret, $code, 1)) {
            Session::flash('danger', '認証コードが一致しませんでした。Google Authenticator の最新の6桁コードを確認して再入力してください。');
            Response::redirect('/setting/2fa');
        }

        $store = new EncryptedAuthStore();
        $store->enableTotp((string)$this->currentUser['name'], $secret);
        SecurityGuard::logEvent('2fa_enabled', (string)$this->currentUser['name'], '2要素認証を有効化');
        Session::remove('pending_totp_secret');
        Session::set('totp_setup_required', false);

        if ($remember) {
            TrustedDevice::trustCurrentBrowser((int)$this->currentUser['id'], Config::totpTrustDays());
        }

        Session::flash('success', '2要素認証（Google Authenticator）を有効にしました。');
        Response::redirect('/setting/2fa');
    }

    public function disableTwoFactor(): never
    {
        $this->requireLogin();
        if (Config::totpMode() === 'required') {
            Session::flash('danger', 'サイト設定により2要素認証が必須になっているため解除できません。');
            Response::redirect('/setting/2fa');
        }

        $password = (string)$this->request->input('current_password', '');
        $store = new EncryptedAuthStore();
        if ($store->verify((string)$this->currentUser['name'], $password) === null) {
            Session::flash('danger', '現在のパスワードが正しくありません。');
            Response::redirect('/setting/2fa');
        }

        $store->disableTotp((string)$this->currentUser['name']);
        TrustedDevice::revokeAllForUser((int)$this->currentUser['id']);
        SecurityGuard::logEvent('2fa_disabled', (string)$this->currentUser['name'], '2要素認証を無効化');
        Session::remove('pending_totp_secret');

        Session::flash('success', '2要素認証を無効にしました。');
        Response::redirect('/setting/2fa');
    }

    public function revokeTrustedDevices(): never
    {
        $this->requireLogin();
        TrustedDevice::revokeAllForUser((int)$this->currentUser['id']);
        Session::flash('success', 'すべての信頼済みブラウザの登録を解除しました。次回ログイン時に認証コードが必要になります。');
        Response::redirect('/setting/2fa');
    }

    public function manageUsers(): never
    {
        $this->requireAdmin();
        $store = new EncryptedAuthStore();
        $authUsers = $store->listUsers();

        $this->render('users/manage_users', [
            'pageTitle' => 'ユーザー管理（暗号化認証ファイル）',
            'authUsers' => $authUsers,
            'authFilePath' => $store->getFilePath(),
        ]);
    }

    public function createUser(): never
    {
        $this->requireAdmin();
        $username = trim((string)$this->request->input('username', ''));
        $password = (string)$this->request->input('password', '');
        $email = trim((string)$this->request->input('email', ''));
        $role = (string)$this->request->input('role', 'user');

        try {
            $store = new EncryptedAuthStore();
            $store->upsertUser($username, $password, $role, $email);
            User::findOrCreateByName($username, $email);
            SecurityGuard::logEvent('user_created', (string)$this->currentUser['name'], "対象: {$username} (role: {$role})");
            Session::flash('success', "ユーザー「{$username}」を暗号化認証ファイルに登録・更新しました。");
        } catch (\Throwable $e) {
            Session::flash('danger', $e->getMessage());
        }
        Response::redirect('/setting/users');
    }

    public function resetUserTwoFactor(): never
    {
        $this->requireAdmin();
        $username = trim((string)$this->request->input('username', ''));

        try {
            $store = new EncryptedAuthStore();
            $store->disableTotp($username);
            $user = User::findByName($username);
            if ($user !== null) {
                TrustedDevice::revokeAllForUser((int)$user['id']);
            }
            SecurityGuard::logEvent('2fa_reset', (string)$this->currentUser['name'], "対象: {$username}");
            Session::flash('success', "ユーザー「{$username}」の2要素認証をリセット（解除）しました。");
        } catch (\Throwable $e) {
            Session::flash('danger', $e->getMessage());
        }
        Response::redirect('/setting/users');
    }

    public function deleteUser(): never
    {
        $this->requireAdmin();
        $username = trim((string)$this->request->input('username', ''));

        if ($username === (string)$this->currentUser['name']) {
            Session::flash('danger', '現在ログイン中の自分自身は削除できません。');
            Response::redirect('/setting/users');
        }

        try {
            $store = new EncryptedAuthStore();
            if ($store->deleteUser($username)) {
                SecurityGuard::logEvent('user_deleted', (string)$this->currentUser['name'], "対象: {$username}");
                Session::flash('success', "ユーザー「{$username}」を暗号化認証ファイルから削除しました（過去記事は保持されます）。");
            } else {
                Session::flash('warning', "ユーザー「{$username}」が見つかりませんでした。");
            }
        } catch (\Throwable $e) {
            Session::flash('danger', $e->getMessage());
        }
        Response::redirect('/setting/users');
    }

    private function getValidPending2fa(): ?array
    {
        $pending = Session::get('pending_2fa');
        if (!is_array($pending) || empty($pending['user_id']) || empty($pending['user_name'])) {
            return null;
        }
        if ((int)($pending['expires_at'] ?? 0) < time()) {
            Session::remove('pending_2fa');
            return null;
        }
        return $pending;
    }

    private function completeLogin(array $user, string $role, bool $totpEnabled): never
    {
        Session::regenerate();
        Session::set('user_id', (int)$user['id']);
        Session::set('user_name', (string)$user['name']);
        Session::set('user_role', $role);
        SecurityGuard::logEvent('login_success', (string)$user['name'], $totpEnabled ? '2FA有効アカウントでログイン' : 'ログイン成功');

        if (Config::totpMode() === 'required' && !$totpEnabled) {
            Session::set('totp_setup_required', true);
            Session::flash('warning', 'このサイトでは2要素認証が必須です。Google Authenticator で設定を完了してください。');
            Response::redirect('/setting/2fa');
        }

        Session::set('totp_setup_required', false);

        $returnTo = (string)Session::get('return_to', '/');
        Session::remove('return_to');
        if (
            $returnTo === '' ||
            !str_starts_with($returnTo, '/') ||
            str_starts_with($returnTo, '//') ||
            str_starts_with($returnTo, '/login')
        ) {
            $returnTo = '/';
        }

        Session::flash('success', 'ログインしました。');
        Response::redirect($returnTo);
    }
}
