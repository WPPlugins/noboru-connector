<?php
/**
 * 機能2「土台直し」の入口。すべて署名つきの呼び出しだけを受け付ける。
 *   GET  /wp-json/noboru/v1/health              サイト全体の設定（検索エンジンに見せない設定など）
 *   GET  /wp-json/noboru/v1/images?page=1       画像の一覧と、いまの説明（alt）
 *   POST /wp-json/noboru/v1/images/{id}/alt     画像の説明（alt）を書く。書く前の値を返す
 *   POST /wp-json/noboru/v1/schema              会社の情報（構造化データ JSON-LD）を書く。書く前の値を返す
 * 書き込みは、本文（記事の中身）を一切変えない。画像の説明は「説明が空の画像」にだけ表示のときに補う。
 */
if (!defined('ABSPATH')) {
    exit;
}

define('NOBORU_SCHEMA_OPTION', 'noboru_schema');

add_action('rest_api_init', function () {
    $auth = 'noboru_verify_request';
    register_rest_route('noboru/v1', '/health', array('methods' => 'GET', 'callback' => 'noboru_rest_health', 'permission_callback' => $auth));
    register_rest_route('noboru/v1', '/images', array('methods' => 'GET', 'callback' => 'noboru_rest_images', 'permission_callback' => $auth));
    register_rest_route('noboru/v1', '/images/(?P<id>\d+)/alt', array('methods' => 'POST', 'callback' => 'noboru_rest_image_alt', 'permission_callback' => $auth));
    register_rest_route('noboru/v1', '/schema', array('methods' => 'POST', 'callback' => 'noboru_rest_schema', 'permission_callback' => $auth));
});

function noboru_rest_health()
{
    $schema = get_option(NOBORU_SCHEMA_OPTION, '');
    return array(
        'blogPublic' => (string) get_option('blog_public', '1') !== '0', // false なら「検索エンジンがサイトをインデックスしないようにする」にチェックが入っている
        'permalink' => (string) get_option('permalink_structure', ''),
        'sitemapsEnabled' => function_exists('wp_sitemaps_get_server') ? (bool) wp_sitemaps_get_server()->sitemaps_enabled() : false,
        'https' => strpos(home_url('/'), 'https://') === 0,
        'target' => noboru_seo_target(),
        'aioseo' => defined('AIOSEO_VERSION') || function_exists('aioseo'),
        'schema' => $schema === '' ? null : (string) $schema,
        'schemaOutput' => noboru_schema_should_output(),
        'theme' => wp_get_theme()->get('Name'),
        'wp' => get_bloginfo('version'),
        'plugin' => NOBORU_CONNECTOR_VERSION,
    );
}

/** @param WP_REST_Request $request */
function noboru_rest_images($request)
{
    $page = max(1, (int) $request->get_param('page'));
    $q = new WP_Query(array(
        'post_type' => 'attachment',
        'post_status' => 'inherit',
        'post_mime_type' => 'image',
        'posts_per_page' => 100,
        'paged' => $page,
        'orderby' => 'ID',
        'order' => 'ASC',
    ));
    $rows = array();
    foreach ($q->posts as $a) {
        $alt = get_post_meta($a->ID, '_wp_attachment_image_alt', true);
        $parent = $a->post_parent ? get_post($a->post_parent) : null;
        $rows[] = array(
            'id' => (int) $a->ID,
            'url' => wp_get_attachment_url($a->ID),
            'file' => basename((string) get_attached_file($a->ID)),
            'title' => get_the_title($a),
            'caption' => (string) $a->post_excerpt,
            'alt' => $alt === '' ? null : (string) $alt,
            'parentId' => $parent ? (int) $parent->ID : null,
            'parentTitle' => $parent ? get_the_title($parent) : null,
            'parentUrl' => $parent && $parent->post_status === 'publish' ? get_permalink($parent) : null,
        );
    }
    return array('page' => $page, 'totalPages' => (int) $q->max_num_pages, 'items' => $rows);
}

/** 本文の例: {"alt":"新しい説明","expect":{"alt":null}} */
function noboru_rest_image_alt($request)
{
    $id = (int) $request['id'];
    $a = get_post($id);
    if (!$a || $a->post_type !== 'attachment') {
        return new WP_Error('noboru_not_found', 'Image not found.', array('status' => 404));
    }
    $body = json_decode((string) $request->get_body(), true);
    if (!is_array($body) || !array_key_exists('alt', $body)) {
        return new WP_Error('noboru_bad_body', 'Invalid JSON.', array('status' => 400));
    }
    $cur = get_post_meta($id, '_wp_attachment_image_alt', true);
    $before = array('alt' => $cur === '' ? null : (string) $cur);
    if (isset($body['expect']) && is_array($body['expect']) && array_key_exists('alt', $body['expect'])) {
        $e = $body['expect']['alt'];
        if ($before['alt'] !== ($e === '' ? null : $e)) {
            return new WP_Error('noboru_conflict', 'Current value differs from expected.', array('status' => 409, 'current' => $before));
        }
    }
    $v = $body['alt'] === null ? '' : sanitize_text_field((string) $body['alt']);
    if ($v === '') {
        delete_post_meta($id, '_wp_attachment_image_alt');
    } else {
        update_post_meta($id, '_wp_attachment_image_alt', wp_slash($v));
    }
    $now = get_post_meta($id, '_wp_attachment_image_alt', true);
    return array('ok' => true, 'id' => $id, 'url' => wp_get_attachment_url($id), 'before' => $before, 'after' => array('alt' => $now === '' ? null : (string) $now));
}

/** 本文の例: {"schema":"{...JSON-LD...}","expect":{"schema":null}} */
function noboru_rest_schema($request)
{
    $body = json_decode((string) $request->get_body(), true);
    if (!is_array($body) || !array_key_exists('schema', $body)) {
        return new WP_Error('noboru_bad_body', 'Invalid JSON.', array('status' => 400));
    }
    $cur = get_option(NOBORU_SCHEMA_OPTION, '');
    $before = array('schema' => $cur === '' ? null : (string) $cur);
    if (isset($body['expect']) && is_array($body['expect']) && array_key_exists('schema', $body['expect'])) {
        $e = $body['expect']['schema'];
        if ($before['schema'] !== ($e === '' ? null : $e)) {
            return new WP_Error('noboru_conflict', 'Current value differs from expected.', array('status' => 409, 'current' => $before));
        }
    }
    if ($body['schema'] === null || $body['schema'] === '') {
        delete_option(NOBORU_SCHEMA_OPTION);
    } else {
        $json = (string) $body['schema'];
        $parsed = json_decode($json, true);
        if (!is_array($parsed) || empty($parsed['@context']) || empty($parsed['@type'])) {
            return new WP_Error('noboru_bad_body', 'Schema must be JSON-LD.', array('status' => 400));
        }
        update_option(NOBORU_SCHEMA_OPTION, wp_json_encode($parsed, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), false);
    }
    $now = get_option(NOBORU_SCHEMA_OPTION, '');
    return array('ok' => true, 'url' => home_url('/'), 'before' => $before, 'after' => array('schema' => $now === '' ? null : (string) $now));
}

/** 会社の情報は、ほかの SEO プラグインが出していないときだけ出す（二重に出さない） */
function noboru_schema_should_output()
{
    return noboru_seo_target() === 'noboru' && !(defined('AIOSEO_VERSION') || function_exists('aioseo'));
}

add_action('wp_head', function () {
    if (!noboru_schema_should_output() || !(is_front_page() || is_home())) {
        return;
    }
    $json = get_option(NOBORU_SCHEMA_OPTION, '');
    if ($json === '') {
        return;
    }
    $data = json_decode((string) $json, true);
    if (!is_array($data)) {
        return;
    }
    // 保存してある値をもう一度安全な形に直してから出す（< > & を文字コードに置き換える）
    echo '<script type="application/ld+json">' . wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . "</script>\n";
}, 5);

/**
 * 本文の画像で説明（alt）が空のものに、画像に登録された説明を表示のときだけ補う。
 * 本文そのものは書き換えない。プラグインを止めれば元どおり。
 */
function noboru_fill_img_alt($tag, $context = '', $attachment_id = 0)
{
    if (preg_match('/\balt\s*=\s*"[^"]+"/i', $tag) || preg_match("/\\balt\\s*=\\s*'[^']+'/i", $tag)) {
        return $tag; // すでに説明がある画像には触らない
    }
    $id = (int) $attachment_id;
    if (!$id && preg_match('/wp-image-(\d+)/', $tag, $m)) {
        $id = (int) $m[1];
    }
    if (!$id) {
        return $tag;
    }
    $alt = get_post_meta($id, '_wp_attachment_image_alt', true);
    if ($alt === '') {
        return $tag;
    }
    $alt = esc_attr($alt);
    if (preg_match('/\balt\s*=\s*(""|\'\')/i', $tag)) {
        return preg_replace('/\balt\s*=\s*(""|\'\')/i', 'alt="' . $alt . '"', $tag, 1);
    }
    return preg_replace('/<img\b/i', '<img alt="' . $alt . '"', $tag, 1);
}
add_filter('wp_content_img_tag', 'noboru_fill_img_alt', 20, 3);
