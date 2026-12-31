<?php
/**
 * BütçeTakip — Google OAuth 2.0 Geri Dönüş (google_callback.php)
 *
 * Akış:
 *   1. `state` (CSRF) ve `code` doğrulanır.
 *   2. Google token ucundan access_token ve profil bilgileri (`sub`, `email`, `name`) alınır.
 *   3. Hesap veritabanında zaten kayıtlıysa doğrudan oturum açılır.
 *   4. Yeni hesap ise HEMEN açılmaz: 6 haneli doğrulama kodu üretilip e-posta gönderilir
 *      ve kullanıcı `dogrula.php` doğrulama ekranına yönlendirilir.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/posta.php';

if (!is_file(__DIR__ . '/google_ayar.php')) {
    header('Location: giris.php?google_eksik=1');
    exit;
}

require_once __DIR__ . '/google_ayar.php';

$beklenen_state = $_SESSION['oauth_state'] ?? '';
$gelen_state    = $_GET['state'] ?? '';
$kod            = $_GET['code'] ?? '';
unset($_SESSION['oauth_state']);

if (isset($_GET['error'])) {
    header('Location: giris.php?google_hata=iptal');
    exit;
}

if ($beklenen_state === '' || !hash_equals($beklenen_state, $gelen_state) || $kod === '') {
    header('Location: giris.php?google_hata=state');
    exit;
}

$yonlendirme_uri = (defined('GOOGLE_REDIRECT_URI') && GOOGLE_REDIRECT_URI !== '')
    ? GOOGLE_REDIRECT_URI
    : google_varsayilan_redirect_uri();

// 1) Token al
$ch = curl_init('https://oauth2.googleapis.com/token');
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 15,
    CURLOPT_POSTFIELDS     => http_build_query([
        'code'          => $kod,
        'client_id'     => GOOGLE_CLIENT_ID,
        'client_secret' => GOOGLE_CLIENT_SECRET,
        'redirect_uri'  => $yonlendirme_uri,
        'grant_type'    => 'authorization_code',
    ]),
]);
$token_yanit = curl_exec($ch);
curl_close($ch);

$token_veri = json_decode((string)$token_yanit, true);
$access_token = $token_veri['access_token'] ?? '';
if ($access_token === '') {
    header('Location: giris.php?google_hata=token');
    exit;
}

// 2) Kullanıcı profil bilgisini al
$ch = curl_init('https://www.googleapis.com/oauth2/v3/userinfo');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 15,
    CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $access_token],
]);
$profil_yanit = curl_exec($ch);
curl_close($ch);

$profil = json_decode((string)$profil_yanit, true);
$google_id = $profil['sub'] ?? '';
$eposta    = mb_strtolower(trim($profil['email'] ?? ''), 'UTF-8');
$ad_soyad  = trim($profil['name'] ?? '');

if ($google_id === '' || $eposta === '' || !filter_var($eposta, FILTER_VALIDATE_EMAIL)) {
    header('Location: giris.php?google_hata=profil');
    exit;
}

if ($ad_soyad === '') {
    $ad_soyad = explode('@', $eposta)[0];
}

// 3) Mevcut kullanıcıysa doğrudan giriş yap
$mevcut_id = google_kullanici_bul($google_id, $eposta);
if ($mevcut_id !== null) {
    session_regenerate_id(true);
    $_SESSION['kullanici_id'] = $mevcut_id;
    header('Location: index.php?hosgeldin=1');
    exit;
}

// 4) Yeni kullanıcı: 6 haneli OTP oluştur, e-posta gönder ve dogrula.php'ye gönder
$aday_veri = [
    'google_id'     => $google_id,
    'ad_soyad'      => mb_substr($ad_soyad, 0, 60, 'UTF-8'),
    'kullanici_adi' => benzersiz_kullanici_adi_uret(explode('@', $eposta)[0]),
    'eposta'        => $eposta,
    'aylik_maas'    => 0,
    'aylik_limit'   => 0,
];

$otp = dogrulama_olustur($eposta, 'google', $aday_veri);
$gonderim = dogrulama_postasi_gonder($eposta, $aday_veri['ad_soyad'], $otp['kod']);

if (!$gonderim['ok']) {
    header('Location: giris.php?google_hata=posta');
    exit;
}

$_SESSION['dogrulama_token'] = $otp['token'];
if ($gonderim['mod'] === 'test') {
    $_SESSION['test_dogrulama_kodu'] = $otp['kod'];
} else {
    unset($_SESSION['test_dogrulama_kodu']);
}

header('Location: dogrula.php');
exit;
