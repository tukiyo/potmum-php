# Changelog

`potmum-ruby` からの移植および `potmum-php` での主な変更点・追加機能をまとめています。

## Qiita 準拠エディタ & Markdown 強化
- **エディタ UI の刷新**: タイトル欄の公開ステータスバッジ、行番号ガター、3モード表示切替（エディタのみ / 2画面 / プレビューのみ）、同時スクロール切替スイッチ、右ペイン切替式の Markdown チートシートを実装。
- **挿入ツールバー & ショートカット**:
  - コードブロック挿入ポップオーバー（言語・ファイル名指定、`diff_<lang>` / Mermaid / Math 対応）
  - テーブル挿入ポップオーバー（6×6 インタラクティブグリッド選択 + 任意サイズ指定）および `3x2` + `Tab` 展開
  - 行頭 `/` によるスラッシュコマンド補完（`/codeblock`, `/table`, `/info`, `/warn`, `/alert`, `/details`, `/mermaid`, `/tasklist`, `/footnote`, `/reference`, `/commentout`）
- **Qiita 拡張 Markdown**:
  - コードブロックのファイル名タブ・シンタックスハイライト・コピーボタン・`diff` / `diff_<lang>` ハイライト・`~~~` ネスト対応
  - 複数バッククオートのコードスパン、CSS `<color>` 型カラーチップ表示
  - `:::note`（`info` / `warn` / `alert`）コールアウト、`<details>` / `<summary>` 折り畳み
  - 脚注（`[^id]`）、参照リンク（`[text][id]`）、バックスラッシュエスケープ、ローカル絵文字ショートコード、安全な HTML サブセット（`<dl>`, `<table>`, `<img width>`, `<!-- -->`）、インライン/ブロック数式
- **Mermaid.js ローカル同梱**: 外部 CDN を使わず `mermaid.min.js` を同梱し、記事閲覧およびライブプレビューで図表描画に対応。

## 印刷・サイトカスタマイズ
- **Word 風印刷スタイル (`@media print`)**: ヘッダー・フッター・サイドバー・作成者・日付・コメント・ボタン類を非表示にし、Microsoft Word 初期青系テーマに近い文書レイアウトで印刷可能に。
- **管理画面のサイト設定 (`/setting/site`)**: 左上ロゴ文字（横幅制限付き）のプロジェクト別変更、未ログインユーザーの閲覧可否（メンバー限定 / 公開）切替、19種類のカラーテーマ設定を追加。

## セキュリティ・認証・情報漏洩対策
- **`.htaccess` 初期値「全拒否」& ホワイトリスト管理**:
  - `public/.htaccess`・ルート `.htaccess`・`.htaccess.template` を初期状態で `Require all denied`（全拒否）に統一。
  - 管理画面 `/setting/security` および CLI `bin/manage_htaccess.php` から IP / CIDR ホワイトリストと Basic 認証併用を安全に編集可能（書式検証・自己ロックアウト防止・自動バックアップ付き）。
- **アプリ層 WAF & 監査ログ (`SecurityGuard`)**:
  - ディレクトリトラバーサル・脆弱性スキャナ・SQLi/XSS 探索・危険 HTTP メソッドの自動遮断、ログイン/2FA 失敗の自動ロック（HTTP 429）、90日保持の監査ログ閲覧・ロック解除 UI を追加。
  - 添付画像の直接配信を禁止し、PHP 認証経由で配信（メンバー限定モード時は未認証直リンクを 403 遮断）。
  - `Content-Security-Policy`、`Cache-Control: no-store`、`X-Frame-Options: DENY`、`X-Robots-Tag: noindex`、`robots.txt` を適用。
- **2要素認証 (Google Authenticator / TOTP)**:
  - ユーザーごとに任意で ON/OFF 可能な RFC 6238 TOTP 2FA とローカル SVG QR コード生成、一定期間再入力不要にする信頼済みデバイス機能を追加。
- **暗号化ファイル認証 & アクセストークン廃止**:
  - OAuth と AccessToken を廃止し、AES-256-GCM 暗号化ファイル（`storage/auth/users.enc`）+ bcrypt ハッシュによる認証へ移行。
  - CLI セットアップ（`bin/setup.php`）およびユーザー管理（`bin/manage_users.php`）でのパスワード入力マスク（`*` 表示）に対応。
- **完全ローカル動作 & セッション隔離**:
  - Gravatar・外部 CDN・Slack 連携を撤廃し、ローカルのプロフィール画像アップロード（未設定時は SVG イニシャルアイコン）に対応。
  - セッション保存先をインスタンス専用 `storage/sessions/` に分離し、インスタンス固有 Cookie 名＋署名検証で複数環境間のセッション混線を防止。

## データベース・検索・運用機能
- **SQLite デフォルト & 日本語 FTS5 trigram 検索**: DB サーバー不要の SQLite を標準採用し、全角/半角・かな/カナゆれ吸収、1〜2文字日本語検索、AND/除外/フレーズ/`tag:` 検索、ハイライトスニペット表示を実装（MySQL / PostgreSQL 切替可）。
- **未使用画像管理 (`/setting/images` & `bin/cleanup_unused_images.php`)**: 最新記事未使用・過去履歴含め完全未使用・DB 未登録孤立ファイルの可視化と安全削除を追加。
- **レンタルサーバー対応**: `app/`, `storage/`, `config/`, `bin/`, `database/` 等への多層 `.htaccess` 保護を配置し、PHP 8.1〜8.6（8.3 基準）完全互換化。
- **移行ツール**: `potmum-ruby`（PostgreSQL / CSV + 添付画像）からの一括移行スクリプト `bin/migrate_from_ruby.php` を追加。
