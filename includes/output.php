<?php
/**
 * SEO プラグインが入っていないとき（または All in One SEO のとき）、
 * ノボルくんが書いたタイトル・説明文をページに出す。
 * Yoast / Rank Math / SEOPress のときは、それぞれのプラグインが自分の欄を出すので、ここでは何もしない。
 */
if (!defined('ABSPATH')) {
    exit;
}

function noboru_current_value($field)
{
    if (!is_singular(array('post', 'page'))) {
        return null;
    }
    if (noboru_seo_target() !== 'noboru') {
        return null;
    }
    $key = $field === 'title' ? NOBORU_META_TITLE : NOBORU_META_DESC;
    $v = get_post_meta(get_queried_object_id(), $key, true);
    return $v === '' ? null : (string) $v;
}

// タイトル（<title>）
add_filter('pre_get_document_title', function ($title) {
    $v = noboru_current_value('title');
    return $v !== null ? $v : $title;
}, 20);

// All in One SEO が入っているときは、その出力を差し替える
add_filter('aioseo_title', function ($title) {
    $v = noboru_current_value('title');
    return $v !== null ? $v : $title;
}, 20);
add_filter('aioseo_description', function ($desc) {
    $v = noboru_current_value('description');
    return $v !== null ? $v : $desc;
}, 20);

// 説明文（<meta name="description">）。All in One SEO が入っていればそちらが出すので出さない
add_action('wp_head', function () {
    if (defined('AIOSEO_VERSION') || function_exists('aioseo')) {
        return;
    }
    $v = noboru_current_value('description');
    if ($v !== null) {
        echo '<meta name="description" content="' . esc_attr($v) . '" />' . "\n";
    }
}, 1);
