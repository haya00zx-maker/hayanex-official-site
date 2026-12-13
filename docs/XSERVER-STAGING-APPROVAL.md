# 非公開ステージング構築の代表審査案

2026年12月13日。sv17285、候補コード 66733f3。未承認、未配置。既存サイトと既存DBは変更しない。

## 認証後の確認と承認条件

XServerアカウントで契約期限と対象サーバーを照合しサーバーパネルを開く。秘密値は記録しない。

- 契約有効、容量と専用DB・ユーザー枠に余裕があり、SSL・復元を含め追加料金0円。
- 全ドメインの配信先、リンクと別名、HTTPS証明書、全体認証機能を確認。
- Web・CLI双方のPHP 8.3と拡張、DBのソケット実パスまたは証明書検証付きTLS、utf8mb4、操作別権限、トランザクションを確認。
- SMTP暗黙TLSと認証方式、送信枠、cron間隔と実行パス、バックアップ対象・世代・別環境への復元方法を確認。

## 工程ごとの決裁

1. **推奨案**　既存契約内の未使用HTTPSホストで、新規領域の public_html だけを配信。private は兄弟かつ全公開先の外。親ドメインから参照可能な場合は中止。**代替案**　Cloud隔離環境を維持しパスを再設計。DNS変更は別決裁。
2. 構築承認後、既存構成と復旧手段を保全し、空の専用領域で全体認証による未認証アクセス拒否を先に確認。SSH/SFTP不可ならXServerファイルマネージャの非公開領域操作、隠しファイル、権限、展開可否を確認。全ZIPを公開領域に置かず、非公開で展開し公開21件と非公開26件を分ける。検査ツールと照合表は候補外の非公開領域に置く。
3. 下記検査後、DB作成承認を得て専用空DBにのみ private/schema.sql を適用。13表・権限を照合。テスト用設定0600、セッション0700、配送停止。架空データで受付、二重送信、認証、MFA、削除、監査、隔離復元を検証。失敗時は入口停止、既存サイト保全、証跡確保。撤去は別承認。
4. 実メール、実職員、本番配置、main統合、公開は別決裁。[運用手順](XSERVER-CANDIDATE-2026-12-12.md)と[代表審査票](REPRESENTATIVE-DECISIONS-2026-12-12.md)参照。

## 配置前診断

Cloudで server/build.py が出力したディレクトリを out とする。今回の files.sha256 の信頼値は以下。転送先で再計算した値を信頼しない。候補変更時は再審査。

```sh
set -eu
pin=430fb3a8b2d17263333429281b54ccd7b6232d5bed92056583190a599dbeb8b7
(cd "$out" && sha256sum -c archive.sha256 && python3 -m zipfile -e xserver-review.zip release)
docker run --rm --pull=never --network none --read-only --tmpfs /tmp \
  -v "$PWD:/source:ro" -v "$out/release:/release:ro" -v "$out/files.sha256:/files.sha256:ro" \
  hayanex-private-php:20261109 sh -ec 'sh dev-only/release-tests/check-transfer.sh "$1"; sh dev-only/release-tests/check-layout.sh' sh "$pin"
```

実機では承認後、秘密設定やセッション作成前に配信外の検査ディレクトリから実行。release は展開先、document_root は管理画面の実公開先、残りの引数には他の全公開先を指定する。両方の終了値0が必要。Web PHPと別名配信を別途確認する。

```sh
/usr/bin/php8.3 verify-transfer.php "$release" files.sha256 "$pin" &&
/usr/bin/php8.3 preflight.php "$release" "$document_root" "$@"
```

ファイルマネージャのみではCLI検査はできない。SSH不可の場合、非公開CLIの代替にcronを使うには登録・解除の別承認、メール通知停止、重複実行防止、結果の非公開保管が必要。確保できなければ中止し、診断PHPを公開しない。
