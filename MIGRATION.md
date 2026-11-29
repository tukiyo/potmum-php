# Potmum-Ruby → Potmum-PHP 移行ガイド

既存の `potmum-ruby`（PostgreSQL + 添付画像）から全データ（ユーザー・記事・編集履歴・タグ・コメント・ストック・いいね・添付画像）を移行する手順です。

- 記事 URL（`/@username/items/:id`）はそのまま維持されます。
- OAuth 認証（`authentications`）は移行せず、全ユーザーの初期アカウントを暗号化認証ファイル（`storage/auth/users.enc`）へ自動登録します。

---

## 1. 事前準備

1. 旧環境の DB をバックアップします：
   ```bash
   pg_dump "$DATABASE_URL" > potmum_ruby_backup_$(date +%Y%m%d).sql
   ```
2. 新環境で `.env` を準備します（未作成なら `php bin/setup.php` を実行）。

---

## 2. データ移行を実行

### 方法 A: PostgreSQL へ直接接続できる場合（推奨）

※ PHP の `pdo_pgsql` 拡張が必要です。

```bash
cd /path/to/potmum-php

# 1. ドライランで件数確認
php bin/migrate_from_ruby.php \
  --pg-url="postgres://DB_USER:DB_PASS@OLD_HOST:5432/potmum_production" \
  --dry-run

# 2. 本番移行
php bin/migrate_from_ruby.php \
  --pg-url="postgres://DB_USER:DB_PASS@OLD_HOST:5432/potmum_production" \
  --truncate \
  --copy-uploads=/path/to/potmum-ruby/public/uploads/attachment_files \
  --admin-user=your_admin_username \
  --password-report=/tmp/potmum_initial_passwords.csv
```

### 方法 B: 直接接続できない場合（CSV 経由）

**旧環境でエクスポート:**
```bash
mkdir -p /tmp/potmum_export
for tbl in users articles revisions tags link_article_tags comments stocks likes attachment_files; do
  psql "$DATABASE_URL" -c "\copy (SELECT * FROM \"${tbl}\") TO '/tmp/potmum_export/${tbl}.csv' WITH (FORMAT csv, HEADER true, NULL '\N', ENCODING 'UTF8')"
done
tar czf /tmp/potmum_uploads.tar.gz -C /path/to/potmum-ruby/public/uploads attachment_files
```

**新環境へ転送・展開してインポート:**
```bash
mkdir -p /tmp/potmum_uploads
tar xzf /tmp/potmum_uploads.tar.gz -C /tmp/potmum_uploads

cd /path/to/potmum-php
php bin/migrate_from_ruby.php --from-csv=/tmp/potmum_export --dry-run

php bin/migrate_from_ruby.php \
  --from-csv=/tmp/potmum_export \
  --truncate \
  --copy-uploads=/tmp/potmum_uploads/attachment_files \
  --admin-user=your_admin_username \
  --password-report=/tmp/potmum_initial_passwords.csv
```

> **S3 等の旧画像 URL を書き換える場合**: 以下2オプションを追加してください（画像は事前にローカルへ同期し `--copy-uploads` で指定）。
> ```bash
> --rewrite-image-url-from="https://your-bucket.s3.amazonaws.com/attachment_files/" \
> --rewrite-image-url-to="/uploads/attachment_files/"
> ```

---

## 3. 移行後の後処理

1. **初期パスワード配布と一時ファイル削除**: `/tmp/potmum_initial_passwords.csv` を配布後、必ず削除します。
   ```bash
   rm -f /tmp/potmum_initial_passwords.csv
   rm -rf /tmp/potmum_export /tmp/potmum_uploads /tmp/potmum_uploads.tar.gz
   ```
2. **パーミッションと IP ホワイトリスト設定**:
   ```bash
   chmod 600 .env storage/auth/users.enc
   php bin/manage_htaccess.php add <許可IPまたはCIDR>
   ```
3. **動作確認**: 記事閲覧・検索・画像表示・編集履歴（diff）を確認し、必要なら `/setting/images` で不要な過去画像を整理します。
