<?php
/**
 * 上のプランの記事。すべて署名つきの呼び出しだけを受け付ける。
 *   POST /wp-json/noboru/v1/posts               記事を1本作る（公開または下書き）
 *   POST /wp-json/noboru/v1/posts/{id}/status   ノボルくんが作った記事を公開・下書きに切り替える（取り下げ・戻し）
 * ノボルくんが作った記事には _noboru_article の印を付け、印のない記事（お客さまが書いたもの）には触らない。
 */
if (!defined('ABSPATH')) {
    exit;
}

define('NOBORU_ARTICLE_META', '_noboru_article');

add_action('rest_api_init', function () {
    $auth = 'noboru_verify_request';
    register_rest_route('noboru/v1', '/posts', array('methods' => 'POST', 'callback' => 'noboru_rest_create_post', 'permission_callback' => $auth));
    register_rest_route('noboru/v1', '/posts/(?P<id>\d+)/status', array('methods' => 'POST', 'callback' => 'noboru_rest_post_status', 'permission_callback' => $auth));
});

/**
 * 本文の例: {"title":"…","content":"<h2>…</h2><p>…</p>","excerpt":"…","status":"publish","featured_media":12,"seo":{"title":"…","description":"…"}}
 */
function noboru_rest_create_post($request)
{
    $b = json_decode((string) $request->get_body(), true);
    if (!is_array($b) || empty($b['title']) || empty($b['content'])) {
        return new WP_Error('noboru_bad_body', 'title and content are required.', array('status' => 400));
    }
    $status = (isset($b['status']) && $b['status'] === 'draft') ? 'draft' : 'publish';
    $author = noboru_article_author();
    $id = wp_insert_post(array(
        'post_type' => 'post',
        'post_status' => $status,
        'post_title' => sanitize_text_field((string) $b['title']),
        'post_content' => wp_kses_post((string) $b['content']),
        'post_excerpt' => isset($b['excerpt']) ? sanitize_text_field((string) $b['excerpt']) : '',
        'post_author' => $author,
        'meta_input' => array(NOBORU_ARTICLE_META => '1'),
    ), true);
    if (is_wp_error($id)) {
        return new WP_Error('noboru_insert_failed', $id->get_error_message(), array('status' => 500));
    }
    if (!empty($b['featured_media'])) {
        $m = get_post((int) $b['featured_media']);
        if ($m && $m->post_type === 'attachment') {
            set_post_thumbnail($id, (int) $b['featured_media']);
        }
    }
    if (isset($b['seo']) && is_array($b['seo'])) {
        $fields = array();
        foreach (array('title', 'description') as $f) {
            if (!empty($b['seo'][$f])) {
                $fields[$f] = (string) $b['seo'][$f];
            }
        }
        if ($fields) {
            noboru_write_fields($id, noboru_seo_target(), $fields);
        }
    }
    return array('ok' => true, 'id' => (int) $id, 'url' => get_permalink($id), 'status' => get_post_status($id));
}

/** 本文の例: {"status":"draft","expect":{"status":"publish"}} */
function noboru_rest_post_status($request)
{
    $id = (int) $request['id'];
    $post = get_post($id);
    if (!$post || $post->post_type !== 'post' || get_post_meta($id, NOBORU_ARTICLE_META, true) !== '1') {
        return new WP_Error('noboru_not_found', 'Noboru article not found.', array('status' => 404));
    }
    $b = json_decode((string) $request->get_body(), true);
    $to = (is_array($b) && isset($b['status']) && in_array($b['status'], array('draft', 'publish'), true)) ? $b['status'] : null;
    if (!$to) {
        return new WP_Error('noboru_bad_body', 'status must be draft or publish.', array('status' => 400));
    }
    $before = array('status' => $post->post_status === 'publish' ? 'publish' : 'draft');
    if (isset($b['expect']['status']) && $b['expect']['status'] !== $before['status']) {
        return new WP_Error('noboru_conflict', 'Current value differs from expected.', array('status' => 409, 'current' => $before));
    }
    wp_update_post(array('ID' => $id, 'post_status' => $to));
    $now = get_post_status($id);
    return array('ok' => true, 'url' => get_permalink($id), 'before' => $before, 'after' => array('status' => $now === 'publish' ? 'publish' : 'draft'));
}

/** 記事の書き手：一番古い管理者（いなければ 0） */
function noboru_article_author()
{
    $u = get_users(array('role' => 'administrator', 'orderby' => 'ID', 'order' => 'ASC', 'number' => 1, 'fields' => 'ID'));
    return $u ? (int) $u[0] : 0;
}
