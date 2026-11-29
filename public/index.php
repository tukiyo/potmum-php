<?php
declare(strict_types=1);

use Potmum\Controllers\ArticlesController;
use Potmum\Controllers\AttachmentFilesController;
use Potmum\Controllers\AuthController;
use Potmum\Controllers\BaseController;
use Potmum\Controllers\CommentsController;
use Potmum\Controllers\HistoryController;
use Potmum\Controllers\LikesController;
use Potmum\Controllers\LobbiesController;
use Potmum\Controllers\RevisionsController;
use Potmum\Controllers\SiteSettingsController;
use Potmum\Controllers\StocksController;
use Potmum\Controllers\TagsController;
use Potmum\Controllers\UsersController;
use Potmum\Core\Autoloader;
use Potmum\Core\Config;
use Potmum\Core\Request;
use Potmum\Core\Response;
use Potmum\Core\Router;
use Potmum\Core\SecurityGuard;
use Potmum\Core\Session;

$rootDir = dirname(__DIR__);

require_once $rootDir . '/app/Core/Autoloader.php';
Autoloader::register($rootDir . '/app');

Config::load($rootDir . '/config/config.php');

if (Config::get('debug', false)) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
}

Session::start();

$request = new Request();

// Application-level WAF inspection (block scanners, path traversal, injection probes early)
$waf = SecurityGuard::inspectRequest($request);
if ($waf['blocked']) {
    SecurityGuard::logEvent('waf_blocked', (string)Session::get('user_name', ''), $waf['reason']);
    Response::sendCommonSecurityHeaders();
    http_response_code($waf['status']);
    header('Content-Type: text/plain; charset=UTF-8');
    echo $waf['status'] === 405 ? 'Method Not Allowed' : 'Forbidden';
    exit;
}

set_exception_handler(static function (\Throwable $e) use ($request): void {
    error_log('[Potmum-PHP] ' . $e->getMessage() . "\n" . $e->getTraceAsString());
    $msg = Config::get('debug', false)
        ? $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')'
        : 'Internal Server Error';
    try {
        $ctrl = new BaseController($request);
        $ctrl->renderError(500, $msg);
    } catch (\Throwable) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=UTF-8');
        echo $msg;
    }
});

$router = new Router();

// Authentication (Encrypted file + optional TOTP 2FA)
$router->get('/login', AuthController::class, 'loginForm');
$router->post('/login', AuthController::class, 'login');
$router->get('/login/2fa', AuthController::class, 'twoFactorForm');
$router->post('/login/2fa', AuthController::class, 'verifyTwoFactor');
$router->delete('/session', AuthController::class, 'logout');
$router->post('/logout', AuthController::class, 'logout');

// Lobbies
$router->get('/', LobbiesController::class, 'root');
$router->get('/newest', LobbiesController::class, 'newest');
$router->get('/popular', LobbiesController::class, 'popular');
$router->get('/comments', LobbiesController::class, 'comments');
$router->get('/search', LobbiesController::class, 'search');
$router->get('/redirect', LobbiesController::class, 'redirector');

// Attachment files (Authenticated serve & Upload)
$router->get('/uploads/attachment_files/{file:[A-Za-z0-9._-]+}', AttachmentFilesController::class, 'serve');
$router->post('/attachment_files', AttachmentFilesController::class, 'create');

// Comments preview & delete
$router->post('/comments/preview', CommentsController::class, 'preview');
$router->delete('/comments/{id:\d+}', CommentsController::class, 'destroy');

// Settings
$router->get('/setting', UsersController::class, 'edit');
$router->put('/setting', UsersController::class, 'update');
$router->get('/setting/password', AuthController::class, 'passwordForm');
$router->put('/setting/password', AuthController::class, 'updatePassword');
$router->get('/setting/2fa', AuthController::class, 'twoFactorSettings');
$router->post('/setting/2fa/enable', AuthController::class, 'enableTwoFactor');
$router->post('/setting/2fa/disable', AuthController::class, 'disableTwoFactor');
$router->post('/setting/2fa/revoke-devices', AuthController::class, 'revokeTrustedDevices');
$router->get('/setting/users', AuthController::class, 'manageUsers');
$router->post('/setting/users', AuthController::class, 'createUser');
$router->post('/setting/users/reset-2fa', AuthController::class, 'resetUserTwoFactor');
$router->delete('/setting/users', AuthController::class, 'deleteUser');
$router->get('/setting/site', SiteSettingsController::class, 'edit');
$router->put('/setting/site', SiteSettingsController::class, 'update');
$router->post('/setting/site/test-slack', SiteSettingsController::class, 'testSlack');
$router->post('/setting/site/test-mail', SiteSettingsController::class, 'testMail');

// Login & edit history list
$router->get('/setting/history', HistoryController::class, 'index');

// Unused image list, cleanup & re-compression
$router->get('/setting/images', AttachmentFilesController::class, 'index');
$router->post('/setting/images/delete', AttachmentFilesController::class, 'deleteSelected');
$router->post('/setting/images/delete-unused', AttachmentFilesController::class, 'deleteUnused');
$router->post('/setting/images/delete-orphans', AttachmentFilesController::class, 'deleteOrphans');
$router->post('/setting/images/compress', AttachmentFilesController::class, 'compressExisting');

// Tags
$router->get('/tags', TagsController::class, 'index');
$router->get('/tags/{id:.+?}/popular', TagsController::class, 'popular');
$router->get('/tags/{id:.+?}/edit', TagsController::class, 'edit');
$router->put('/tags/{id:.+?}', TagsController::class, 'update');
$router->get('/tags/{id:.+?}', TagsController::class, 'show');

// Legacy user redirect
$router->get('/users/{name:[A-Za-z0-9\-_]+}', UsersController::class, 'redirectLegacy');

// User & Article scoped routes (/@:name/...)
$router->get('/@{name:[A-Za-z0-9\-_]+}/items/new', ArticlesController::class, 'newForm');
$router->post('/@{name:[A-Za-z0-9\-_]+}/items/preview', ArticlesController::class, 'preview');
$router->get('/@{name:[A-Za-z0-9\-_]+}/items/{id:[A-Za-z0-9\-_]+}/edit', ArticlesController::class, 'edit');
$router->get('/@{name:[A-Za-z0-9\-_]+}/items/{article_id:[A-Za-z0-9\-_]+}/revisions/{rev_id:\d+}/preview', RevisionsController::class, 'preview');
$router->get('/@{name:[A-Za-z0-9\-_]+}/items/{article_id:[A-Za-z0-9\-_]+}/revisions/{rev_id:\d+}', RevisionsController::class, 'show');
$router->get('/@{name:[A-Za-z0-9\-_]+}/items/{article_id:[A-Za-z0-9\-_]+}/revisions', RevisionsController::class, 'index');
$router->post('/@{name:[A-Za-z0-9\-_]+}/items/{article_id:[A-Za-z0-9\-_]+}/comments', CommentsController::class, 'create');
$router->get('/@{name:[A-Za-z0-9\-_]+}/items/{article_id:[A-Za-z0-9\-_]+}/stock', StocksController::class, 'show');
$router->post('/@{name:[A-Za-z0-9\-_]+}/items/{article_id:[A-Za-z0-9\-_]+}/stock', StocksController::class, 'create');
$router->delete('/@{name:[A-Za-z0-9\-_]+}/items/{article_id:[A-Za-z0-9\-_]+}/stock', StocksController::class, 'destroy');
$router->post('/@{name:[A-Za-z0-9\-_]+}/items/{article_id:[A-Za-z0-9\-_]+}/like', LikesController::class, 'create');
$router->delete('/@{name:[A-Za-z0-9\-_]+}/items/{article_id:[A-Za-z0-9\-_]+}/like', LikesController::class, 'destroy');
$router->get('/@{name:[A-Za-z0-9\-_]+}/items/{id:[A-Za-z0-9\-_]+}', ArticlesController::class, 'show');
$router->put('/@{name:[A-Za-z0-9\-_]+}/items/{id:[A-Za-z0-9\-_]+}', ArticlesController::class, 'update');
$router->delete('/@{name:[A-Za-z0-9\-_]+}/items/{id:[A-Za-z0-9\-_]+}', ArticlesController::class, 'destroy');
$router->get('/@{name:[A-Za-z0-9\-_]+}/items', ArticlesController::class, 'index');
$router->post('/@{name:[A-Za-z0-9\-_]+}/items', ArticlesController::class, 'create');

$router->get('/@{name:[A-Za-z0-9\-_]+}/drafts', UsersController::class, 'drafts');
$router->get('/@{name:[A-Za-z0-9\-_]+}/stocks', UsersController::class, 'stocks');
$router->get('/@{name:[A-Za-z0-9\-_]+}/comments', UsersController::class, 'comments');
$router->get('/@{name:[A-Za-z0-9\-_]+}', UsersController::class, 'show');

$router->dispatch($request);
