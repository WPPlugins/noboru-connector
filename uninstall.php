<?php
/**
 * プラグインを削除したときの後始末。接続の設定と、会社の情報（構造化データ）を消す。
 * 書き換えたタイトル・説明文・画像の説明・記事は、お客さまのサイトの内容なので残す。
 */
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}
delete_option('noboru_connector');
delete_option('noboru_schema');
