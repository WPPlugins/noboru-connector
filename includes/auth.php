<?php
/**
 * ノボルくんとの間の合言葉（共有の秘密）と署名の確かめ。
 * 署名 = HMAC-SHA256(秘密, 時刻 + "\n" + メソッド + "\n" + パス + "\n" + 本文の sha256)
 */
if (!defined('ABSPATH')) {
    exit;
}

function noboru_get_settings()
{
    $s = get_option(NOBORU_OPTION, array());
    return is_array($s) ? $s : array();
}

function noboru_is_connected()
{
    $s = noboru_get_settings();
    return !empty($s['secret']) && !empty($s['site_id']);
}

/** 署名する文字列を作る（ノボルくん側の signString と同じ並び） */
function noboru_sign_string($timestamp, $method, $path, $body)
{
    return $timestamp . "\n" . strtoupper($method) . "\n" . $path . "\n" . hash('sha256', $body);
}

function noboru_signature($secret, $timestamp, $method, $path, $body)
{
    return hash_hmac('sha256', noboru_sign_string($timestamp, $method, $path, $body), $secret);
}

/**
 * REST の呼び出しが本当にノボルくんからかを確かめる。
 * @param WP_REST_Request $request
 * @return true|WP_Error
 */
function noboru_verify_request($request)
{
    $s = noboru_get_settings();
    if (empty($s['secret'])) {
        return new WP_Error('noboru_not_connected', 'Not connected to Noboru.', array('status' => 403));
    }
    $ts = (string) $request->get_header('x_noboru_timestamp');
    $sig = (string) $request->get_header('x_noboru_signature');
    if ($ts === '' || $sig === '' || !ctype_digit($ts)) {
        return new WP_Error('noboru_bad_signature', 'Missing signature.', array('status' => 401));
    }
    if (abs(time() - (int) $ts) > NOBORU_MAX_SKEW) {
        return new WP_Error('noboru_bad_signature', 'Request too old.', array('status' => 401));
    }
    $path = '/' . ltrim($request->get_route(), '/');
    $expected = noboru_signature($s['secret'], $ts, $request->get_method(), $path, (string) $request->get_body());
    if (!hash_equals($expected, strtolower($sig))) {
        return new WP_Error('noboru_bad_signature', 'Bad signature.', array('status' => 401));
    }
    return true;
}
