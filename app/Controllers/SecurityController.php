<?php
declare(strict_types=1);

namespace Potmum\Controllers;

use Potmum\Core\Config;
use Potmum\Core\Response;
use Potmum\Core\SecurityGuard;
use Potmum\Core\Session;
use Potmum\Services\HtaccessManager;

class SecurityController extends BaseController
{
    public function index(): never
    {
        $this->requireAdmin();
        $htConfig = HtaccessManager::loadConfig();
        $clientIp = SecurityGuard::clientIp();

        $this->render('users/security', [
            'pageTitle' => 'セキュリティ・監査ログ',
            'activeLocks' => SecurityGuard::activeLocks(),
            'auditLogs' => SecurityGuard::recentLogs(100),
            'privateMode' => Config::isPrivateMode(),
            'totpMode' => Config::totpMode(),
            'totpTrustDays' => Config::totpTrustDays(),
            'htConfig' => $htConfig,
            'htPreview' => HtaccessManager::buildBlock(
                $htConfig['entries'],
                $htConfig['basic_auth_enabled'],
                $htConfig['htpasswd_path']
            ),
            'clientIp' => $clientIp,
            'publicWritable' => is_writable(HtaccessManager::publicHtaccessPath()),
            'rootWritable' => is_writable(HtaccessManager::rootHtaccessPath()),
            'htErrors' => [],
            'htInput' => null,
        ]);
    }

    public function updateHtaccess(): never
    {
        $this->requireAdmin();

        $rawText = (string)$this->request->input('whitelist_raw', '');
        $basicAuthEnabled = ((int)$this->request->input('basic_auth_enabled', 0)) !== 0;
        $htpasswdPath = trim((string)$this->request->input('htpasswd_path', ''));
        $syncRoot = ((int)$this->request->input('sync_root', 0)) !== 0;
        $allowSelfLockout = ((int)$this->request->input('allow_self_lockout', 0)) !== 0;
        $clientIp = SecurityGuard::clientIp();

        $parsed = HtaccessManager::parseAndValidate($rawText);
        $errors = $parsed['errors'];

        // Self-lockout guard: prevent admin from accidentally locking themselves out of Apache
        if (empty($errors) && !$allowSelfLockout && $clientIp !== '' && $clientIp !== '0.0.0.0') {
            if (!HtaccessManager::ipMatchesWhitelist($clientIp, $parsed['entries'])) {
                $errors[] = "現在のあなたのIPアドレス（{$clientIp}）がホワイトリストに含まれていません。このまま保存すると自分自身もアクセス拒否（403）になります。現在のIPを追加するか、「現在のIPを含めずに保存する」にチェックを入れてください。";
            }
        }

        if (empty($errors)) {
            $res = HtaccessManager::saveAndApply($rawText, $basicAuthEnabled, $htpasswdPath, $syncRoot);
            if ($res['ok']) {
                $cnt = count($parsed['entries']);
                $summary = $cnt === 0 ? '全拒否に設定' : "許可IP {$cnt} 件へ更新" . ($basicAuthEnabled ? ' (Basic認証併用)' : '');
                SecurityGuard::logEvent('htaccess_updated', (string)$this->currentUser['name'], $summary);

                $msg = $cnt === 0
                    ? '.htaccess を「全拒否（Require all denied）」に更新しました。'
                    : ".htaccess のIPホワイトリスト（{$cnt}件）を更新しました。";
                if (!empty($res['warnings'])) {
                    $msg .= ' ※注意: ' . implode(' / ', $res['warnings']);
                }
                Session::flash('success', $msg);
                Response::redirect('/setting/security');
            }
            $errors = $res['errors'];
        }

        $htConfig = [
            'entries' => $parsed['entries'],
            'raw_text' => $rawText,
            'basic_auth_enabled' => $basicAuthEnabled,
            'htpasswd_path' => $htpasswdPath,
            'sync_root' => $syncRoot,
        ];

        $this->render('users/security', [
            'pageTitle' => 'セキュリティ・監査ログ',
            'activeLocks' => SecurityGuard::activeLocks(),
            'auditLogs' => SecurityGuard::recentLogs(100),
            'privateMode' => Config::isPrivateMode(),
            'totpMode' => Config::totpMode(),
            'totpTrustDays' => Config::totpTrustDays(),
            'htConfig' => $htConfig,
            'htPreview' => HtaccessManager::buildBlock(
                $parsed['entries'],
                $basicAuthEnabled,
                $htpasswdPath
            ),
            'clientIp' => $clientIp,
            'publicWritable' => is_writable(HtaccessManager::publicHtaccessPath()),
            'rootWritable' => is_writable(HtaccessManager::rootHtaccessPath()),
            'htErrors' => $errors,
        ], 400);
    }

    public function unlock(): never
    {
        $this->requireAdmin();
        $rateKey = trim((string)$this->request->input('rate_key', ''));
        if ($rateKey === '__ALL__') {
            SecurityGuard::clearAllLocks();
            SecurityGuard::logEvent('lock_cleared', (string)$this->currentUser['name'], 'すべてのロックを一括解除');
            Session::flash('success', 'すべてのログインロックを解除しました。');
        } elseif ($rateKey !== '') {
            SecurityGuard::unlockKey($rateKey);
            SecurityGuard::logEvent('lock_cleared', (string)$this->currentUser['name'], "ロック解除: {$rateKey}");
            Session::flash('success', "ロック（{$rateKey}）を解除しました。");
        }
        Response::redirect('/setting/security');
    }
}
