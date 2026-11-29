<?php
declare(strict_types=1);

namespace Potmum\Services;

use Potmum\Core\Config;
use Potmum\Core\Database;
use Potmum\Models\AttachmentFile;
use Potmum\Models\User;

/**
 * Pure-PHP GD image optimizer (zero external libraries).
 * - Single-file optimize() for new uploads.
 * - Batch recompressExistingAttachments() & recompressExistingAvatars() with atomic
 *   DB reference rewriting (attachment_files, revisions.body, comments.body, users.avatar).
 * - Preserves animated GIFs untouched and strips EXIF metadata automatically.
 */
class ImageOptimizer
{
    public static function isAvailable(): bool
    {
        return extension_loaded('gd');
    }

    /**
     * Check whether a single file on disk is a candidate for re-compression.
     */
    public static function isCompressibleFile(string $diskPath, int $maxDimension = 1920): bool
    {
        if (!is_file($diskPath) || !self::isAvailable()) {
            return false;
        }
        $info = @getimagesize($diskPath);
        if (!is_array($info) || empty($info[0]) || empty($info[1]) || empty($info['mime'])) {
            return false;
        }
        $mime = (string)$info['mime'];
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return false;
        }
        $srcW = (int)$info[0];
        $srcH = (int)$info[1];
        $origSize = (int)(filesize($diskPath) ?: 0);
        $needsResize = $srcW > $maxDimension || $srcH > $maxDimension;

        if ($mime === 'image/webp' && !$needsResize && $origSize <= 300 * 1024) {
            return false;
        }
        return true;
    }

    /**
     * Count existing attachment images that are candidates for re-compression.
     *
     * @return array{count:int, total_bytes:int}
     */
    public static function countCompressibleAttachments(?int $filterUserId = null, int $maxDimension = 1920): array
    {
        if (!self::isAvailable()) {
            return ['count' => 0, 'total_bytes' => 0];
        }
        $count = 0;
        $bytes = 0;
        foreach (AttachmentFile::all($filterUserId) as $att) {
            $filename = basename((string)$att['file']);
            if ($filename === '') {
                continue;
            }
            $diskPath = AttachmentFile::diskPath($filename);
            if (self::isCompressibleFile($diskPath, $maxDimension)) {
                $count++;
                $bytes += (int)(filesize($diskPath) ?: 0);
            }
        }
        return ['count' => $count, 'total_bytes' => $bytes];
    }

    /**
     * Optimize a newly uploaded image file on disk.
     *
     * @return array{filename:string, path:string, optimized:bool}
     */
    public static function optimize(string $diskPath, string $filename, int $maxDimension = 1920, int $quality = 82): array
    {
        $unchanged = ['filename' => $filename, 'path' => $diskPath, 'optimized' => false];
        $encoded = self::encodeToTemp($diskPath, $filename, $maxDimension, $quality);
        if ($encoded === null) {
            return $unchanged;
        }

        $dir = dirname($diskPath);
        $newFilename = pathinfo($filename, PATHINFO_FILENAME) . '.' . $encoded['ext'];
        $newPath = $dir . '/' . $newFilename;

        if (!@rename($encoded['tmp_path'], $newPath)) {
            @unlink($encoded['tmp_path']);
            return $unchanged;
        }
        @chmod($newPath, 0644);
        if ($newPath !== $diskPath && is_file($diskPath)) {
            @unlink($diskPath);
        }

        return [
            'filename' => $newFilename,
            'path' => $newPath,
            'optimized' => true,
        ];
    }

    /**
     * Re-compress already-uploaded attachment images and atomically update all DB references
     * (attachment_files.file, revisions.body, comments.body) whenever filenames change.
     *
     * @return array{
     *   available:bool,
     *   processed_count:int,
     *   compressed_count:int,
     *   skipped_count:int,
     *   before_bytes:int,
     *   after_bytes:int,
     *   saved_bytes:int,
     *   updated_revisions:int,
     *   updated_comments:int,
     *   items:array<int, array>
     * }
     */
    public static function recompressExistingAttachments(
        ?int $filterUserId = null,
        int $maxDimension = 1920,
        int $quality = 82,
        bool $dryRun = false
    ): array {
        $result = [
            'available' => self::isAvailable(),
            'processed_count' => 0,
            'compressed_count' => 0,
            'skipped_count' => 0,
            'before_bytes' => 0,
            'after_bytes' => 0,
            'saved_bytes' => 0,
            'updated_revisions' => 0,
            'updated_comments' => 0,
            'items' => [],
        ];

        if (!$result['available']) {
            return $result;
        }

        $attachments = AttachmentFile::all($filterUserId);
        foreach ($attachments as $att) {
            $id = (int)$att['id'];
            $oldFilename = basename((string)$att['file']);
            if ($oldFilename === '') {
                continue;
            }
            $oldPath = AttachmentFile::diskPath($oldFilename);
            if (!is_file($oldPath)) {
                $result['skipped_count']++;
                continue;
            }

            $result['processed_count']++;
            $encoded = self::encodeToTemp($oldPath, $oldFilename, $maxDimension, $quality);
            if ($encoded === null) {
                $result['skipped_count']++;
                continue;
            }

            $before = $encoded['orig_size'];
            $after = $encoded['new_size'];
            $newFilename = pathinfo($oldFilename, PATHINFO_FILENAME) . '.' . $encoded['ext'];

            if ($dryRun) {
                @unlink($encoded['tmp_path']);
                $result['compressed_count']++;
                $result['before_bytes'] += $before;
                $result['after_bytes'] += $after;
                $result['saved_bytes'] += max(0, $before - $after);
                $result['items'][] = [
                    'id' => $id,
                    'old_file' => $oldFilename,
                    'new_file' => $newFilename,
                    'before_bytes' => $before,
                    'after_bytes' => $after,
                ];
                continue;
            }

            $dir = dirname($oldPath);
            $newPath = $dir . '/' . $newFilename;
            $renamedExt = ($newFilename !== $oldFilename);

            if ($renamedExt) {
                // Move new compressed file into place while keeping $oldPath until DB commit succeeds
                if (!@rename($encoded['tmp_path'], $newPath)) {
                    @unlink($encoded['tmp_path']);
                    $result['skipped_count']++;
                    continue;
                }
                @chmod($newPath, 0644);

                try {
                    $counts = Database::transaction(static function () use ($id, $oldFilename, $newFilename): array {
                        Database::execute(
                            'UPDATE attachment_files SET file = ?, updated_at = ? WHERE id = ?',
                            [$newFilename, Database::now(), $id]
                        );

                        $revUpdated = 0;
                        $revs = Database::fetchAll(
                            'SELECT id, body FROM revisions WHERE body LIKE ?',
                            ['%' . $oldFilename . '%']
                        );
                        foreach ($revs as $rev) {
                            $oldBody = (string)$rev['body'];
                            if (str_contains($oldBody, $oldFilename)) {
                                $newBody = str_replace($oldFilename, $newFilename, $oldBody);
                                Database::execute(
                                    'UPDATE revisions SET body = ? WHERE id = ?',
                                    [$newBody, (int)$rev['id']]
                                );
                                $revUpdated++;
                            }
                        }

                        $comUpdated = 0;
                        $comments = Database::fetchAll(
                            'SELECT id, body FROM comments WHERE body LIKE ?',
                            ['%' . $oldFilename . '%']
                        );
                        foreach ($comments as $com) {
                            $oldBody = (string)$com['body'];
                            if (str_contains($oldBody, $oldFilename)) {
                                $newBody = str_replace($oldFilename, $newFilename, $oldBody);
                                Database::execute(
                                    'UPDATE comments SET body = ? WHERE id = ?',
                                    [$newBody, (int)$com['id']]
                                );
                                $comUpdated++;
                            }
                        }

                        return ['revisions' => $revUpdated, 'comments' => $comUpdated];
                    });

                    // DB commit succeeded: now remove the old uncompressed file
                    if (is_file($oldPath)) {
                        @unlink($oldPath);
                    }
                    $result['updated_revisions'] += $counts['revisions'];
                    $result['updated_comments'] += $counts['comments'];
                } catch (\Throwable) {
                    // Rollback: remove newly created file, keep original untouched
                    if (is_file($newPath)) {
                        @unlink($newPath);
                    }
                    $result['skipped_count']++;
                    continue;
                }
            } else {
                // Same filename (e.g. .jpg -> smaller .jpg): replace atomically on disk
                if (!@rename($encoded['tmp_path'], $oldPath)) {
                    @unlink($encoded['tmp_path']);
                    $result['skipped_count']++;
                    continue;
                }
                @chmod($oldPath, 0644);
            }

            $result['compressed_count']++;
            $result['before_bytes'] += $before;
            $result['after_bytes'] += $after;
            $result['saved_bytes'] += max(0, $before - $after);
            $result['items'][] = [
                'id' => $id,
                'old_file' => $oldFilename,
                'new_file' => $newFilename,
                'before_bytes' => $before,
                'after_bytes' => $after,
            ];
        }

        return $result;
    }

    /**
     * Re-compress already-uploaded profile avatars and update users.avatar atomically.
     *
     * @return array{available:bool, processed_count:int, compressed_count:int, skipped_count:int, before_bytes:int, after_bytes:int, saved_bytes:int}
     */
    public static function recompressExistingAvatars(int $maxDimension = 512, int $quality = 82, bool $dryRun = false): array
    {
        $result = [
            'available' => self::isAvailable(),
            'processed_count' => 0,
            'compressed_count' => 0,
            'skipped_count' => 0,
            'before_bytes' => 0,
            'after_bytes' => 0,
            'saved_bytes' => 0,
        ];
        if (!$result['available']) {
            return $result;
        }

        User::ensureAvatarColumn();
        $avatarsDir = rtrim((string)Config::get('uploads.avatars_dir'), '/');
        $users = Database::fetchAll("SELECT id, avatar FROM users WHERE avatar IS NOT NULL AND avatar != ''");

        foreach ($users as $u) {
            $uid = (int)$u['id'];
            $oldFilename = basename((string)$u['avatar']);
            $oldPath = $avatarsDir . '/' . $oldFilename;
            if ($oldFilename === '' || !is_file($oldPath)) {
                $result['skipped_count']++;
                continue;
            }
            $result['processed_count']++;
            $encoded = self::encodeToTemp($oldPath, $oldFilename, $maxDimension, $quality);
            if ($encoded === null) {
                $result['skipped_count']++;
                continue;
            }

            $before = $encoded['orig_size'];
            $after = $encoded['new_size'];
            $newFilename = pathinfo($oldFilename, PATHINFO_FILENAME) . '.' . $encoded['ext'];

            if ($dryRun) {
                @unlink($encoded['tmp_path']);
            } else {
                $newPath = $avatarsDir . '/' . $newFilename;
                if (!@rename($encoded['tmp_path'], $newPath)) {
                    @unlink($encoded['tmp_path']);
                    $result['skipped_count']++;
                    continue;
                }
                @chmod($newPath, 0644);
                if ($newFilename !== $oldFilename) {
                    Database::execute('UPDATE users SET avatar = ?, updated_at = ? WHERE id = ?', [$newFilename, Database::now(), $uid]);
                    if (is_file($oldPath)) {
                        @unlink($oldPath);
                    }
                }
            }

            $result['compressed_count']++;
            $result['before_bytes'] += $before;
            $result['after_bytes'] += $after;
            $result['saved_bytes'] += max(0, $before - $after);
        }

        return $result;
    }

    /**
     * Encode an optimized temporary copy of an image file without modifying the original.
     *
     * @return array{tmp_path:string, ext:string, orig_size:int, new_size:int}|null
     */
    private static function encodeToTemp(string $diskPath, string $filename, int $maxDimension, int $quality): ?array
    {
        if (!self::isCompressibleFile($diskPath, $maxDimension)) {
            return null;
        }

        $info = @getimagesize($diskPath);
        if (!is_array($info) || empty($info[0]) || empty($info[1]) || empty($info['mime'])) {
            return null;
        }

        $srcW = (int)$info[0];
        $srcH = (int)$info[1];
        $mime = (string)$info['mime'];
        $origSize = (int)(filesize($diskPath) ?: 0);
        $needsResize = $srcW > $maxDimension || $srcH > $maxDimension;

        $src = match ($mime) {
            'image/jpeg' => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($diskPath) : false,
            'image/png' => function_exists('imagecreatefrompng') ? @imagecreatefrompng($diskPath) : false,
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($diskPath) : false,
            default => false,
        };
        if ($src === false) {
            return null;
        }

        $scale = $needsResize ? min($maxDimension / $srcW, $maxDimension / $srcH) : 1.0;
        $dstW = max(1, (int)round($srcW * $scale));
        $dstH = max(1, (int)round($srcH * $scale));

        $dst = imagecreatetruecolor($dstW, $dstH);
        if ($dst === false) {
            unset($src);
            return null;
        }

        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        if ($transparent !== false) {
            imagefilledrectangle($dst, 0, 0, $dstW, $dstH, $transparent);
        }
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);
        unset($src);

        $dir = dirname($diskPath);
        $tmpOut = $dir . '/.opt_' . bin2hex(random_bytes(8));
        $newExt = '';
        $encoded = false;

        if (function_exists('imagewebp')) {
            $newExt = 'webp';
            $encoded = @imagewebp($dst, $tmpOut, $quality);
        } elseif ($mime === 'image/jpeg' && function_exists('imagejpeg')) {
            $newExt = 'jpg';
            $encoded = @imagejpeg($dst, $tmpOut, $quality);
        } elseif ($mime === 'image/png' && function_exists('imagepng') && $needsResize) {
            $newExt = 'png';
            $encoded = @imagepng($dst, $tmpOut, 7);
        }
        unset($dst);

        if (!$encoded || !is_file($tmpOut)) {
            if (is_file($tmpOut)) {
                @unlink($tmpOut);
            }
            return null;
        }

        $newSize = (int)(filesize($tmpOut) ?: 0);
        if ($newSize <= 0 || (!$needsResize && $newSize >= $origSize)) {
            @unlink($tmpOut);
            return null;
        }

        return [
            'tmp_path' => $tmpOut,
            'ext' => $newExt,
            'orig_size' => $origSize,
            'new_size' => $newSize,
        ];
    }
}
