<?php
/**
 * タイトルと説明文をどこに保存するかを決める。
 * よく使われる SEO プラグインが入っていれば、その欄に書く（画面の表示もそのプラグインに任せる）。
 * 入っていなければ、このプラグイン自身の欄に書き、output.php が出力する。
 */
if (!defined('ABSPATH')) {
    exit;
}

/** 書き込み先の名前を返す: yoast / rankmath / seopress / noboru */
function noboru_seo_target()
{
    if (defined('WPSEO_VERSION')) {
        return 'yoast';
    }
    if (defined('RANK_MATH_VERSION') || class_exists('RankMath')) {
        return 'rankmath';
    }
    if (defined('SEOPRESS_VERSION')) {
        return 'seopress';
    }
    return 'noboru'; // All in One SEO や、SEO プラグインなしのとき（output.php が出力する）
}

/** 書き込み先ごとの meta の名前 */
function noboru_meta_keys($target)
{
    switch ($target) {
        case 'yoast':
            return array('title' => '_yoast_wpseo_title', 'description' => '_yoast_wpseo_metadesc');
        case 'rankmath':
            return array('title' => 'rank_math_title', 'description' => 'rank_math_description');
        case 'seopress':
            return array('title' => '_seopress_titles_title', 'description' => '_seopress_titles_desc');
        default:
            return array('title' => NOBORU_META_TITLE, 'description' => NOBORU_META_DESC);
    }
}

/**
 * いまの値をそのまま返す（空なら null）。
 * null は「その欄が使われていない（テーマや SEO プラグインの決まりで作られている）」という意味。
 */
function noboru_read_fields($post_id, $target)
{
    $keys = noboru_meta_keys($target);
    $out = array();
    foreach ($keys as $field => $key) {
        if (metadata_exists('post', $post_id, $key)) {
            $v = get_post_meta($post_id, $key, true);
            $out[$field] = ($v === '' ? null : (string) $v);
        } else {
            $out[$field] = null;
        }
    }
    return $out;
}

/**
 * 値を書く。null を渡すと、その欄を消して元の決まり（テーマや SEO プラグインの既定）に戻す。
 * $fields に含まれない欄は触らない。
 */
function noboru_write_fields($post_id, $target, $fields)
{
    $keys = noboru_meta_keys($target);
    foreach ($fields as $field => $value) {
        if (!isset($keys[$field])) {
            continue;
        }
        if ($value === null || $value === '') {
            delete_post_meta($post_id, $keys[$field]);
        } else {
            update_post_meta($post_id, $keys[$field], wp_slash(sanitize_text_field($value)));
        }
    }
    if (function_exists('clean_post_cache')) {
        clean_post_cache($post_id);
    }
}
