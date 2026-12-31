<?php
/**
 * BütçeTakip — Google OAuth 2.0 Başlatıcı (google_giris.php)
 *
 * Kullanıcıyı Google'ın resmi hesap seçme ve izin ekranına yönlendirir.
 * CSRF koruması için rastgele bir `oauth_state` değeri oturuma yazılır.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/functions.php';

if (!is_file(__DIR__ . '/google_ayar.php')) {
    header('Location: giris.php?google_eksik=1');
    exit;
}

require_once __DIR__ . '/google_ayar.php';

if (!defined('GOOGLE_CLIENT_ID') || GOOGLE_CLIENT_ID === '' || !defined('GOOGLE_CLIENT_SECRET') || GOOGLE_CLIENT_SECRET === '') {
    header('Location: giris.php?google_eksik=1');
    exit;
}

$yonlendirme_uri = (defined('GOOGLE_REDIRECT_URI') && GOOGLE_REDIRECT_URI !== '')
    ? GOOGLE_REDIRECT_URI
    : google_varsayilan_redirect_uri();

$_SESSION['oauth_state'] = bin2hex(random_bytes(16));

$parametreler = [
    'client_id'     => GOOGLE_CLIENT_ID,
    'redirect_uri'  => $yonlendirme_uri,
    'response_type' => 'code',
    'scope'         => 'openid email profile',
    'state'         => $_SESSION['oauth_state'],
    'access_type'   => 'online',
    'prompt'        => 'select_account',
];

header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($parametreler));
exit;
