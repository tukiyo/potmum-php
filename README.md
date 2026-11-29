# Potmum-PHP

チーム向け Markdown ナレッジ共有ツール `potmum-ruby` の **ゼロ依存 PHP 移植版** です。  
Composer / Node.js / 外部 CDN は不要で、PHP 8.1+ と Apache（または内蔵サーバー）だけで完結して動作します。

- 変更点・機能追加の履歴は **[CHANGELOG.md](./CHANGELOG.md)** を参照してください。
- `potmum-ruby` からのデータ移行は **[MIGRATION.md](./MIGRATION.md)** を参照してください。

---

## 主な特徴

- **Qiita 準拠エディタ & Markdown**: 下書き自動保存・コードブロック挿入・テーブルグリッド挿入・`/` コマンド補完・`3x2`+Tab 展開・`:::note`・`<details>`・カラーチップ・脚注・Mermaid.js（ローカル同梱）
- **快適な閲覧 & インク節約印刷**: ビジネス向け UI・自動ダークモード・スクロール追従目次・スマホ最適化・ページ番号付き Word 風インク節約印刷
- **画像管理の自動化**: クリップボード貼付・アップロード時自動圧縮（WebP/JPEG）・未使用画像の自動削除・既存画像の一括再圧縮（Web / CLI）
- **高精度な日本語全文検索**: デフォルト DB は SQLite（FTS5 trigram + 全角/半角・かな/カナ正規化）。MySQL / PostgreSQL にも対応
- **強固なセキュリティ**:
  - 外部通信ゼロ（Gravatar / 外部 CDN 撤廃、CSP 遮断、ローカルアイコン対応）
  - AES-256-GCM 暗号化認証ファイル（`storage/auth/users.enc`）+ Google Authenticator 2要素認証（信頼済みデバイス対応）
  - `.htaccess` 初期値「全拒否」＋CLI（`bin/manage_htaccess.php`）による IP ホワイトリスト管理
  - アプリ層 WAF・総当たりロック・添付画像の認証経由配信・インスタンス別セッション隔離
- **運用・通知機能**: ログイン/編集履歴一覧（`/setting/history`）、サイト設定（ブランド名・公開範囲・19色テーマ・コメント ON/OFF 初期 OFF）、任意のメール / Slack Webhook 通知（初期 OFF）

---

## 動作要件

- **PHP 8.1 〜 8.6**（PHP 8.3 動作確認済み）
- 標準拡張: `pdo`, `pdo_sqlite`（MySQL/PostgreSQL 利用時は `pdo_mysql`/`pdo_pgsql`）, `openssl`, `mbstring`, `json`, `fileinfo`（サーバー側画像圧縮を使う場合は `gd`）
- Web サーバー: Apache 2.4+（レンタルサーバー対応・多層 `.htaccess` 保護済み）

---

## クイックスタート（ローカル起動）

```bash
cd potmum-php
php bin/setup.php
php -S 127.0.0.1:8080 -t public bin/dev_router.php
```

ブラウザで `http://127.0.0.1:8080` を開き、セットアップ時に作成した管理者アカウントでログインします。

> **MySQL / PostgreSQL を使う場合**: 先に `.env.example` を `.env` にコピーして `DB_DRIVER` と接続情報を設定してから `php bin/setup.php` を実行してください。

---

## 本番環境（Apache / レンタルサーバー）への設置

1. ファイルをアップロードし、`php bin/setup.php` を実行します（SSH 不可の場合はローカル実行後の `.env`・`storage/` を含めてアップロード可）。
   - 可能であれば DocumentRoot を `potmum-php/public` に設定してください。
   - DocumentRoot を変更できないレンタルサーバーでも、フォルダごと配置して動作します（非公開ディレクトリは多層 `.htaccess` で保護済み）。サブディレクトリ配置時は `.env` に `ROOT_URL` と `BASE_PATH` を設定してください。
2. パーミッションを設定します：
   ```bash
   chmod 600 .env storage/auth/users.enc
   chmod 700 storage/auth storage/sessions
   chmod -R 775 storage/db public/uploads
   ```
3. **IP ホワイトリストを設定します**（初期状態の `.htaccess` は全拒否です）：
   ```bash
   php bin/manage_htaccess.php add 203.0.113.10
   ```
   CIDR 指定（例: `192.168.1.0/24`）や Basic 認証の併用設定も `bin/manage_htaccess.php` から安全に管理できます。

---

## 管理 CLI コマンド一覧

```bash
# ユーザー管理 (list / add / passwd / role / reset-2fa / delete)
php bin/manage_users.php list
php bin/manage_users.php add tanaka --email=tanaka@example.com
php bin/manage_users.php passwd tanaka

# .htaccess IPホワイトリスト管理 (show / add / remove / deny-all)
php bin/manage_htaccess.php show
php bin/manage_htaccess.php add 192.168.1.0/24

# 未使用画像の確認・削除 (--delete / --strict / --include-orphans)
php bin/cleanup_unused_images.php
php bin/cleanup_unused_images.php --delete --strict

# 既存の未圧縮画像を一括再圧縮 (--apply で実行 / デフォルトは dry-run)
php bin/compress_existing_images.php
php bin/compress_existing_images.php --apply
```
