<?php
/**
 * Plugin Name:       Noboru Connector
 * Description:       Connects this site to Noboru-kun (seo.givehopestudio.app). Lets the service read and update page titles, meta descriptions, image alt text and site structured data, and publish articles for the upper plan (only posts it created are ever changed). Every change is recorded with its previous value and can be reverted.
 * Version:           0.4.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Give Hope Studio
 * Author URI:        https://givehopestudio.app
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       noboru-connector
 * Plugin URI:        https://seo.givehopestudio.app
 */

if (!defined('ABSPATH')) {
    exit;
}

define('NOBORU_CONNECTOR_VERSION', '0.4.0');
define('NOBORU_API_BASE', 'https://asia-northeast1-noboru-10a89.cloudfunctions.net');
define('NOBORU_OPTION', 'noboru_connector');
define('NOBORU_META_TITLE', '_noboru_title');
define('NOBORU_META_DESC', '_noboru_description');
define('NOBORU_MAX_SKEW', 300); // 署名の時刻のずれは5分まで

require_once __DIR__ . '/includes/seo-fields.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/rest.php';
require_once __DIR__ . '/includes/output.php';
require_once __DIR__ . '/includes/foundation.php';
require_once __DIR__ . '/includes/articles.php';
require_once __DIR__ . '/includes/admin.php';

register_uninstall_hook(__FILE__, 'noboru_connector_uninstall');

/**
 * プラグインを削除したとき、接続の鍵だけを消す。
 * 書き換えたタイトル・説明文は残す（戻すかどうかは解約のときにお客さまが選ぶため）。
 */
function noboru_connector_uninstall()
{
    delete_option(NOBORU_OPTION);
}
