<?php
/**
 * ノボルくんが呼ぶ入口（REST API）。すべて署名つきの呼び出しだけを受け付ける。
 *   GET  /wp-json/noboru/v1/ping              つながっているかの確認
 *   GET  /wp-json/noboru/v1/pages?page=1      公開中の投稿・固定ページの一覧と、いまのタイトル・説明文
 *   POST /wp-json/noboru/v1/pages/{id}/seo    タイトル・説明文を書く。書く前の値を返す
 *   POST /wp-json/noboru/v1/connect           接続コードでつなぐ（これだけは署名ではなく、サイトの管理者としてのログインが必要）
 */
if (!defined('ABSPATH')) {
    exit;
}

add_action('rest_api_init', function () {
    $auth = 'noboru_verify_request';

    register_rest_route('noboru/v1', '/ping', array(
        'methods' => 'GET',
        'callback' => 'noboru_rest_ping',
        'permission_callback' => $auth,
    ));

    register_rest_route('noboru/v1', '/pages', array(
        'methods' => 'GET',
        'callback' => 'noboru_rest_pages',
        'permission_callback' => $auth,
    ));

    // 「WordPress とつなぐ」ボタン用。サイトの管理者が許可したときだけ使える（アプリケーションパスワードでのログイン）
    register_rest_route('noboru/v1', '/connect', array(
        'methods' => 'POST',
        'callback' => 'noboru_rest_connect',
        'permission_callback' => function () {
            return current_user_can('manage_options');
        },
        'args' => array(
            'code' => array('type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_text_field'),
        ),
    ));

    register_rest_route('noboru/v1', '/pages/(?P<id>\d+)/seo', array(
        'methods' => 'POST',
        'callback' => 'noboru_rest_update_seo',
        'permission_callback' => $auth,
    ));
});

function noboru_rest_connect($request)
{
    $done = noboru_do_connect((string) $request->get_param('code'));
    if (is_wp_error($done)) {
        return $done;
    }
    return array('ok' => true, 'plugin' => NOBORU_CONNECTOR_VERSION);
}

function noboru_rest_ping()
{
    return array(
        'ok' => true,
        'plugin' => NOBORU_CONNECTOR_VERSION,
        'wp' => get_bloginfo('version'),
        'target' => noboru_seo_target(),
        'home' => home_url('/'),
    );
}

function noboru_page_row($post, $target)
{
    $excerpt = has_excerpt($post) ? get_the_excerpt($post) : '';
    return array(
        'id' => (int) $post->ID,
        'type' => $post->post_type,
        'url' => get_permalink($post),
        'postTitle' => get_the_title($post),
        'excerpt' => $excerpt,
        'modified' => get_post_modified_time('c', true, $post),
        'seo' => noboru_read_fields($post->ID, $target),
    );
}

/** @param WP_REST_Request $request */
function noboru_rest_pages($request)
{
    $page = max(1, (int) $request->get_param('page'));
    $per = 100;
    $q = new WP_Query(array(
        'post_type' => array('post', 'page'),
        'post_status' => 'publish',
        'posts_per_page' => $per,
        'paged' => $page,
        'orderby' => 'ID',
        'order' => 'ASC',
        'no_found_rows' => false,
    ));
    $target = noboru_seo_target();
    $rows = array();
    foreach ($q->posts as $post) {
        $rows[] = noboru_page_row($post, $target);
    }
    return array(
        'target' => $target,
        'page' => $page,
        'totalPages' => (int) $q->max_num_pages,
        'items' => $rows,
    );
}

/**
 * 本文の例: {"title": "新しいタイトル", "description": "新しい説明文", "expect": {"title": "いまの値", "description": null}}
 * expect があれば、いまの値がそれと違うとき書かずに 409 を返す（人が手で直したものを上書きしないため）。
 * @param WP_REST_Request $request
 */
function noboru_rest_update_seo($request)
{
    $id = (int) $request['id'];
    $post = get_post($id);
    if (!$post || $post->post_status !== 'publish' || !in_array($post->post_type, array('post', 'page'), true)) {
        return new WP_Error('noboru_not_found', 'Post not found.', array('status' => 404));
    }
    $body = json_decode((string) $request->get_body(), true);
    if (!is_array($body)) {
        return new WP_Error('noboru_bad_body', 'Invalid JSON.', array('status' => 400));
    }

    $target = noboru_seo_target();
    $before = noboru_read_fields($id, $target);

    if (isset($body['expect']) && is_array($body['expect'])) {
        foreach ($body['expect'] as $field => $value) {
            if (array_key_exists($field, $before) && $before[$field] !== ($value === '' ? null : $value)) {
                return new WP_Error('noboru_conflict', 'Current value differs from expected.', array(
                    'status' => 409,
                    'current' => $before,
                ));
            }
        }
    }

    $fields = array();
    foreach (array('title', 'description') as $field) {
        if (array_key_exists($field, $body)) {
            $fields[$field] = $body[$field] === null ? null : (string) $body[$field];
        }
    }
    if (!$fields) {
        return new WP_Error('noboru_bad_body', 'Nothing to change.', array('status' => 400));
    }

    noboru_write_fields($id, $target, $fields);

    return array(
        'ok' => true,
        'id' => $id,
        'url' => get_permalink($post),
        'target' => $target,
        'before' => $before,
        'after' => noboru_read_fields($id, $target),
    );
}
