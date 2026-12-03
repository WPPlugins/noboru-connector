<?php
/**
 * 管理画面「設定 → ノボルくん」。
 * お客さまが、ノボルくんから届いた「接続コード」を入れて「つなぐ」を押すと、
 * このサイトだけの合言葉を作ってノボルくんに渡す（これが書き換えの許可になる）。
 */
if (!defined('ABSPATH')) {
    exit;
}

add_action('admin_menu', function () {
    add_options_page('ノボルくん', 'ノボルくん', 'manage_options', 'noboru-connector', 'noboru_admin_page');
});

add_action('admin_post_noboru_connect', 'noboru_admin_connect');
add_action('admin_post_noboru_disconnect', 'noboru_admin_disconnect');

// 結果の知らせは URL に載せず、その人だけの一時保存に入れて次の画面で出す
function noboru_admin_redirect($msg, $type = 'success')
{
    set_transient('noboru_notice_' . get_current_user_id(), array('msg' => (string) $msg, 'type' => $type === 'error' ? 'error' : 'success'), 120);
    wp_safe_redirect(admin_url('options-general.php?page=noboru-connector'));
    exit;
}

/**
 * 接続コードを使ってノボルくんとつなぐ（管理画面のボタンと、ノボルくんの「WordPress とつなぐ」ボタンの両方から使う）。
 * このサイトだけの合言葉を作ってノボルくんに渡し、受け取ったサイト番号と一緒に保存する。
 * @return true|WP_Error
 */
function noboru_do_connect($raw_code)
{
    $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $raw_code));
    if ($code === '') {
        return new WP_Error('noboru_no_code', '接続コードを入れてください。', array('status' => 400));
    }

    $secret = wp_generate_password(64, false, false);
    $res = wp_remote_post(NOBORU_API_BASE . '/wpPair', array(
        'timeout' => 20,
        'headers' => array('Content-Type' => 'application/json'),
        'body' => wp_json_encode(array(
            'code' => $code,
            'home' => home_url('/'),
            'secret' => $secret,
            'plugin' => NOBORU_CONNECTOR_VERSION,
            'target' => noboru_seo_target(),
        )),
    ));
    if (is_wp_error($res)) {
        return new WP_Error('noboru_unreachable', 'ノボルくんにつながりませんでした：' . $res->get_error_message(), array('status' => 502));
    }
    $status = wp_remote_retrieve_response_code($res);
    $json = json_decode(wp_remote_retrieve_body($res), true);
    if ($status !== 200 || empty($json['siteId'])) {
        $err = isset($json['message']) ? sanitize_text_field((string) $json['message']) : 'もう一度お試しください。';
        return new WP_Error('noboru_pair_failed', 'つなげませんでした：' . $err, array('status' => 400));
    }

    update_option(NOBORU_OPTION, array(
        'secret' => $secret,
        'site_id' => sanitize_text_field($json['siteId']),
        'connected_at' => time(),
    ), false);
    return true;
}

function noboru_admin_connect()
{
    if (!current_user_can('manage_options')) {
        wp_die('権限がありません。');
    }
    check_admin_referer('noboru_connect');

    $code = isset($_POST['noboru_code']) ? sanitize_text_field(wp_unslash($_POST['noboru_code'])) : '';
    $done = noboru_do_connect($code);
    if (is_wp_error($done)) {
        noboru_admin_redirect($done->get_error_message(), 'error');
    }
    noboru_admin_redirect('ノボルくんとつながりました。');
}

function noboru_admin_disconnect()
{
    if (!current_user_can('manage_options')) {
        wp_die('権限がありません。');
    }
    check_admin_referer('noboru_disconnect');
    delete_option(NOBORU_OPTION);
    noboru_admin_redirect('ノボルくんとの接続を切りました。これまでの書き換えはそのまま残っています。');
}

function noboru_admin_page()
{
    if (!current_user_can('manage_options')) {
        return;
    }
    $s = noboru_get_settings();
    $target = noboru_seo_target();
    $targets = array(
        'yoast' => 'Yoast SEO の欄に書きます',
        'rankmath' => 'Rank Math の欄に書きます',
        'seopress' => 'SEOPress の欄に書きます',
        'noboru' => 'このプラグインの欄に書き、ページに出します',
    );
    echo '<div class="wrap"><h1>ノボルくん</h1>';

    $notice = get_transient('noboru_notice_' . get_current_user_id());
    if (is_array($notice) && !empty($notice['msg'])) {
        delete_transient('noboru_notice_' . get_current_user_id());
        $type = $notice['type'] === 'error' ? 'notice-error' : 'notice-success';
        echo '<div class="notice ' . esc_attr($type) . '"><p>' . esc_html($notice['msg']) . '</p></div>';
    }

    echo '<p>ノボルくんは、このサイトのページのタイトルと説明文を、検索での見え方が良くなるように書き直します。書き換えはすべて、元の内容と一緒にノボルくんに記録され、いつでも元に戻せます。</p>';
    echo '<p>タイトル・説明文の書き込み先：<strong>' . esc_html($targets[$target]) . '</strong></p>';

    if (noboru_is_connected()) {
        echo '<p><span class="dashicons dashicons-yes-alt" style="color:#2e7d32"></span> つながっています（' .
            esc_html(wp_date('Y-m-d H:i', (int) $s['connected_at'])) . ' から）</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('noboru_disconnect');
        echo '<input type="hidden" name="action" value="noboru_disconnect" />';
        submit_button('接続を切る', 'secondary', 'submit', false, array('onclick' => "return confirm('ノボルくんとの接続を切りますか？これまでの書き換えはそのまま残ります。');"));
        echo '</form>';
    } else {
        echo '<h2>つなぐ</h2><p>ノボルくんから届いた「接続コード」を入れて、「つなぐ」を押してください。</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('noboru_connect');
        echo '<input type="hidden" name="action" value="noboru_connect" />';
        echo '<input type="text" name="noboru_code" class="regular-text" autocomplete="off" placeholder="例：ABCD2345" /> ';
        submit_button('つなぐ', 'primary', 'submit', false);
        echo '</form>';
    }
    echo '<p style="margin-top:2em;color:#666">お問い合わせ：<a href="mailto:support@givehopestudio.app">support@givehopestudio.app</a>／<a href="https://seo.givehopestudio.app/privacy" target="_blank" rel="noopener">プライバシーポリシー</a></p>';
    echo '</div>';
}
