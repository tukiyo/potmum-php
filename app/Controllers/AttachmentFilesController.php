<?php
declare(strict_types=1);

namespace Potmum\Controllers;

use Potmum\Core\Config;
use Potmum\Core\Response;
use Potmum\Core\SecurityGuard;
use Potmum\Core\Session;
use Potmum\Core\View;
use Potmum\Models\AttachmentFile;
use Potmum\Services\ImageOptimizer;
use Potmum\Services\UnusedImageService;

class AttachmentFilesController extends BaseController
{
    /**
     * GET /uploads/attachment_files/{file}
     * Serve uploaded images ONLY after authentication check (prevents direct URL leakage in private mode).
     */
    public function serve(array $params): never
    {
        $rawName = (string)($params['file'] ?? '');
        $filename = basename($rawName);

        if (Config::isPrivateMode() && $this->currentUser === null) {
            SecurityGuard::logEvent('unauthorized_image', '', '未ログインでの画像アクセス拒否: ' . $filename);
            http_response_code(403);
            header('Content-Type: text/plain; charset=UTF-8');
            header('X-Content-Type-Options: nosniff');
            echo 'Forbidden';
            exit;
        }

        if ($filename === '' || $filename !== $rawName || !preg_match('/\A[A-Za-z0-9._-]+\z/', $filename)) {
            $this->renderError(404, 'Not Found');
        }

        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $allowedExts = (array)Config::get('uploads.allowed_extensions', ['jpg', 'jpeg', 'gif', 'png', 'webp']);
        if (!in_array($ext, $allowedExts, true)) {
            $this->renderError(404, 'Not Found');
        }

        $uploadDir = realpath((string)Config::get('uploads.dir'));
        $diskPath = $uploadDir !== false ? realpath($uploadDir . '/' . $filename) : false;
        if ($uploadDir === false || $diskPath === false || !str_starts_with($diskPath, $uploadDir . DIRECTORY_SEPARATOR) || !is_file($diskPath)) {
            $this->renderError(404, 'Not Found');
        }

        $mimeMap = [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
        ];
        $mime = $mimeMap[$ext] ?? 'application/octet-stream';

        http_response_code(200);
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string)filesize($diskPath));
        header('X-Content-Type-Options: nosniff');
        header('Cross-Origin-Resource-Policy: same-origin');
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: ' . (Config::isPrivateMode() ? 'private, no-cache, max-age=0' : 'private, max-age=3600'));
        readfile($diskPath);
        exit;
    }

    /**
     * POST /attachment_files.json
     * Upload an image from the article editor (button or drag-and-drop).
     */
    public function create(): never
    {
        $this->requireLogin();

        if (!Config::useAttachmentFile()) {
            Response::json([], 404, '画像アップロード機能は無効です。');
        }

        if (empty($this->request->files['file']) || !is_array($this->request->files['file'])) {
            Response::json([], 400, 'ファイルが指定されていません。');
        }

        $file = $this->request->files['file'];
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            Response::json([], 400, 'ファイルのアップロードに失敗しました。');
        }

        $maxBytes = (int)Config::get('uploads.max_size_bytes', 10 * 1024 * 1024);
        if ((int)($file['size'] ?? 0) <= 0 || (int)$file['size'] > $maxBytes) {
            Response::json([], 400, 'ファイルサイズが上限（' . View::formatBytes($maxBytes) . '）を超えています。');
        }

        $tmpPath = (string)$file['tmp_name'];
        $origName = (string)($file['name'] ?? '');
        $origExt = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowedExts = (array)Config::get('uploads.allowed_extensions', ['jpg', 'jpeg', 'gif', 'png', 'webp']);

        // Verify actual MIME type first (supports clipboard-pasted blobs without file extensions)
        $mime = '';
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $mime = (string)finfo_file($finfo, $tmpPath);
                unset($finfo);
            }
        }
        if ($mime === '' && function_exists('getimagesize')) {
            $info = @getimagesize($tmpPath);
            if (is_array($info) && !empty($info['mime'])) {
                $mime = (string)$info['mime'];
            }
        }

        $mimeToExt = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ];
        if (!isset($mimeToExt[$mime])) {
            Response::json([], 400, '許可されていない画像形式です（' . implode(', ', $allowedExts) . ' のみ対応）。');
        }

        $ext = ($origExt !== '' && in_array($origExt, $allowedExts, true) && (
            $origExt === $mimeToExt[$mime] || ($origExt === 'jpeg' && $mime === 'image/jpeg')
        )) ? $origExt : $mimeToExt[$mime];

        if (!in_array($ext, $allowedExts, true)) {
            Response::json([], 400, '許可されていない画像形式です（' . implode(', ', $allowedExts) . ' のみ対応）。');
        }

        // Exact potmum-ruby filename format: <timestamp>-<64hex>.<ext>
        $newFilename = time() . '-' . bin2hex(random_bytes(32)) . '.' . $ext;
        $uploadDir = rtrim((string)Config::get('uploads.dir'), '/');
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        $destPath = $uploadDir . '/' . $newFilename;

        if (!move_uploaded_file($tmpPath, $destPath)) {
            Response::json([], 500, 'ファイルの保存に失敗しました。ディレクトリの書き込み権限を確認してください。');
        }
        @chmod($destPath, 0644);

        // Optional server-side GD compression fallback if GD is available
        $opt = ImageOptimizer::optimize($destPath, $newFilename, 1920, 82);
        $newFilename = $opt['filename'];

        $record = AttachmentFile::create((int)$this->currentUser['id'], $newFilename);

        Response::json([
            'id' => (int)$record['id'],
            'file' => $newFilename,
            'url' => AttachmentFile::publicUrl($newFilename),
        ], 201);
    }

    /**
     * GET /setting/images
     * Unused uploaded image management dashboard.
     */
    public function index(): never
    {
        $this->requireLogin();

        $canManageAll = $this->canManageAllImages();
        $filterUserId = $canManageAll ? null : (int)$this->currentUser['id'];
        $analysis = UnusedImageService::analyze($filterUserId);

        $filter = (string)$this->request->query('filter', 'unused_current');
        if (!in_array($filter, ['unused_current', 'unused_strict', 'used', 'all', 'orphans'], true)) {
            $filter = 'unused_current';
        }

        $filteredItems = array_values(array_filter($analysis['items'], static function (array $item) use ($filter): bool {
            return match ($filter) {
                'unused_current' => $item['status'] !== 'used',
                'unused_strict' => $item['status'] === 'unused',
                'used' => $item['status'] === 'used',
                'all' => true,
                default => false,
            };
        }));

        $gdAvailable = ImageOptimizer::isAvailable();
        $compressible = ImageOptimizer::countCompressibleAttachments($filterUserId, 1920);

        $this->render('attachment_files/index', [
            'pageTitle' => 'アップロード画像の管理・未使用画像削除',
            'filter' => $filter,
            'items' => $filteredItems,
            'orphans' => $analysis['orphans'],
            'summary' => $analysis['summary'],
            'canManageAll' => $canManageAll,
            'gdAvailable' => $gdAvailable,
            'compressible' => $compressible,
        ]);
    }

    /**
     * POST /setting/images/compress
     * Re-compress existing uncompressed attachment images (and rewrite article/comment URLs atomically).
     */
    public function compressExisting(): never
    {
        $this->requireLogin();

        $filter = (string)$this->request->input('filter', 'all');
        if (!ImageOptimizer::isAvailable()) {
            Session::flash('warning', 'サーバーに PHP GD 拡張が有効になっていないため、既存画像のサーバー側再圧縮を実行できません。');
            Response::redirect('/setting/images?filter=' . rawurlencode($filter));
        }

        $restrictUserId = $this->canManageAllImages() ? null : (int)$this->currentUser['id'];
        $res = ImageOptimizer::recompressExistingAttachments($restrictUserId, 1920, 82, false);

        if ($res['compressed_count'] > 0) {
            SecurityGuard::logEvent(
                'images_compressed',
                (string)$this->currentUser['name'],
                "既存画像再圧縮 {$res['compressed_count']} 件 (削減: " . View::formatBytes($res['saved_bytes']) . ')'
            );
            $msg = "既存画像 {$res['compressed_count']} 件を再圧縮しました（"
                . View::formatBytes($res['before_bytes']) . ' → ' . View::formatBytes($res['after_bytes'])
                . ' / 削減容量: ' . View::formatBytes($res['saved_bytes']) . '）。';
            if ($res['updated_revisions'] > 0 || $res['updated_comments'] > 0) {
                $msg .= " 記事履歴 {$res['updated_revisions']} 件・コメント {$res['updated_comments']} 件のリンクも自動更新しました。";
            }
            Session::flash('success', $msg);
        } else {
            Session::flash('info', '再圧縮対象の画像はありませんでした（すべての画像は既に最適化済みかアニメーションGIFです）。');
        }

        Response::redirect('/setting/images?filter=' . rawurlencode($filter));
    }

    /**
     * POST /setting/images/delete
     * Delete user-selected uploaded images (DB record + disk file).
     */
    public function deleteSelected(): never
    {
        $this->requireLogin();

        $ids = $this->request->input('ids', []);
        if (!is_array($ids)) {
            $ids = [$ids];
        }
        $allowInUse = ((int)$this->request->input('allow_in_use', 0)) !== 0;
        $filter = (string)$this->request->input('filter', 'unused_current');
        $restrictUserId = $this->canManageAllImages() ? null : (int)$this->currentUser['id'];

        $result = UnusedImageService::deleteByIds($ids, $restrictUserId, $allowInUse);

        if ($result['deleted_count'] > 0) {
            SecurityGuard::logEvent('images_deleted', (string)$this->currentUser['name'], "選択削除 {$result['deleted_count']} 件");
            $msg = "{$result['deleted_count']} 件の画像を削除しました（削減容量: " . View::formatBytes($result['freed_bytes']) . '）。';
            if ($result['skipped_count'] > 0) {
                $msg .= "（{$result['skipped_count']} 件は使用中または権限対象外のためスキップ）";
            }
            Session::flash('success', $msg);
        } else {
            Session::flash('warning', '削除対象の画像が選択されていないか、使用中のためスキップされました。');
        }

        Response::redirect('/setting/images?filter=' . rawurlencode($filter));
    }

    /**
     * POST /setting/images/delete-unused
     * Bulk delete all unused images.
     */
    public function deleteUnused(): never
    {
        $this->requireLogin();

        $mode = (string)$this->request->input('mode', 'current');
        $includePastRevisions = $mode !== 'strict';
        $restrictUserId = $this->canManageAllImages() ? null : (int)$this->currentUser['id'];

        $result = UnusedImageService::deleteAllUnused($includePastRevisions, $restrictUserId);

        if ($result['deleted_count'] > 0) {
            SecurityGuard::logEvent('images_deleted', (string)$this->currentUser['name'], "未使用一括削除 {$result['deleted_count']} 件");
            Session::flash(
                'success',
                "未使用画像 {$result['deleted_count']} 件を一括削除しました（削減容量: " . View::formatBytes($result['freed_bytes']) . '）。'
            );
        } else {
            Session::flash('info', '削除対象の未使用画像はありませんでした。');
        }

        $filter = $includePastRevisions ? 'unused_current' : 'unused_strict';
        Response::redirect('/setting/images?filter=' . rawurlencode($filter));
    }

    /**
     * POST /setting/images/delete-orphans
     * Delete untracked orphan files physically present in uploads/attachment_files.
     */
    public function deleteOrphans(): never
    {
        $this->requireLogin();
        if (!$this->canManageAllImages()) {
            $this->renderError(403, 'Forbidden');
        }

        $files = $this->request->input('files', []);
        if (!is_array($files)) {
            $files = [$files];
        }

        $result = UnusedImageService::deleteOrphanFiles($files, false);
        if ($result['deleted_count'] > 0) {
            SecurityGuard::logEvent('images_deleted', (string)$this->currentUser['name'], "未使用一括削除 {$result['deleted_count']} 件");
            Session::flash(
                'success',
                "DB未登録ファイル {$result['deleted_count']} 件を削除しました（削減容量: " . View::formatBytes($result['freed_bytes']) . '）。'
            );
        } else {
            Session::flash('warning', '削除対象の未登録ファイルがありませんでした（記事で使用中のファイルは保護されます）。');
        }

        Response::redirect('/setting/images?filter=orphans');
    }

    private function canManageAllImages(): bool
    {
        return $this->isAdmin || (bool)Config::get('uploads.allow_all_users_cleanup', true);
    }
}
