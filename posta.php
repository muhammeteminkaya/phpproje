<?php
/**
 * BütçeTakip — Saf PHP SMTP E-posta Gönderici (posta.php)
 *
 * Harici kütüphane kullanmadan SSL (port 465) veya STARTTLS (port 587)
 * üzerinden Gmail / kurumsal SMTP sunucularına 6 haneli HTML doğrulama
 * kodu gönderir.
 *
 * `posta_ayar.php` tanımlı değilse:
 *   - Yerel XAMPP ortamında `mod => 'test'` döndürür (akış test edilebilir).
 *   - Canlı sunucuda `ok => false, mod => 'kapali'` döndürür (kod ekranda gösterilmez).
 */

if (is_file(__DIR__ . '/posta_ayar.php')) {
    require_once __DIR__ . '/posta_ayar.php';
}

/**
 * SMTP sunucusunun yanıtını çok satırlı biçimde okur ve 3 haneli kodu döndürür.
 */
function smtp_yanit_oku($soket) {
    $yanit = '';
    while ($satir = fgets($soket, 515)) {
        $yanit .= $satir;
        if (strlen($satir) >= 4 && $satir[3] === ' ') {
            break;
        }
    }
    return $yanit;
}

/**
 * SMTP komutunu gönderir ve beklenen yanıt kodu gelmezse false döndürür.
 */
function smtp_komut($soket, $komut, $beklenen_kodlar, &$hata) {
    fwrite($soket, $komut . "\r\n");
    $yanit = smtp_yanit_oku($soket);
    $kod   = (int)substr($yanit, 0, 3);
    if (!in_array($kod, $beklenen_kodlar, true)) {
        $hata = 'SMTP hatası (' . $kod . '): ' . trim($yanit);
        return false;
    }
    return true;
}

/**
 * SMTP üzerinden UTF-8 HTML e-posta gönderir.
 */
function smtp_posta_gonder($alici_eposta, $konu, $html_govde, &$hata = '') {
    $host        = defined('SMTP_HOST') ? SMTP_HOST : '';
    $port        = defined('SMTP_PORT') ? (int)SMTP_PORT : 465;
    $kullanici   = defined('SMTP_KULL') ? SMTP_KULL : '';
    $sifre       = defined('SMTP_SIFRE') ? SMTP_SIFRE : '';
    $gonderen_ad = defined('SMTP_GONDEREN_AD') ? SMTP_GONDEREN_AD : 'BütçeTakip';

    if ($host === '' || $kullanici === '' || $sifre === '') {
        $hata = 'SMTP ayarları eksik.';
        return false;
    }

    $baglam = stream_context_create([
        'ssl' => [
            'verify_peer'      => true,
            'verify_peer_name' => true,
        ],
    ]);

    $adres = ($port === 465 ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $soket = @stream_socket_client($adres, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $baglam);
    if (!$soket) {
        $hata = 'SMTP sunucusuna bağlanılamadı: ' . $errstr . ' (' . $errno . ')';
        return false;
    }

    stream_set_timeout($soket, 15);
    $selam = smtp_yanit_oku($soket);
    if ((int)substr($selam, 0, 3) !== 220) {
        $hata = 'SMTP karşılama yanıtı geçersiz: ' . trim($selam);
        fclose($soket);
        return false;
    }

    $istemci_ad = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $istemci_ad = preg_replace('/[^a-zA-Z0-9.-]/', '', explode(':', $istemci_ad)[0]) ?: 'localhost';

    if (!smtp_komut($soket, 'EHLO ' . $istemci_ad, [250], $hata)) {
        fclose($soket);
        return false;
    }

    if ($port === 587) {
        if (!smtp_komut($soket, 'STARTTLS', [220], $hata)) {
            fclose($soket);
            return false;
        }
        if (!@stream_socket_enable_crypto($soket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            $hata = 'TLS şifrelemesi başlatılamadı.';
            fclose($soket);
            return false;
        }
        if (!smtp_komut($soket, 'EHLO ' . $istemci_ad, [250], $hata)) {
            fclose($soket);
            return false;
        }
    }

    if (!smtp_komut($soket, 'AUTH LOGIN', [334], $hata)
        || !smtp_komut($soket, base64_encode($kullanici), [334], $hata)
        || !smtp_komut($soket, base64_encode($sifre), [235], $hata)
        || !smtp_komut($soket, 'MAIL FROM:<' . $kullanici . '>', [250], $hata)
        || !smtp_komut($soket, 'RCPT TO:<' . $alici_eposta . '>', [250, 251], $hata)
        || !smtp_komut($soket, 'DATA', [354], $hata)) {
        fclose($soket);
        return false;
    }

    $kodlanmis_konu = '=?UTF-8?B?' . base64_encode($konu) . '?=';
    $kodlanmis_ad   = '=?UTF-8?B?' . base64_encode($gonderen_ad) . '?=';

    $basliklar = [
        'Date: ' . date('r'),
        'From: ' . $kodlanmis_ad . ' <' . $kullanici . '>',
        'To: <' . $alici_eposta . '>',
        'Subject: ' . $kodlanmis_konu,
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
    ];

    $mesaj = implode("\r\n", $basliklar) . "\r\n\r\n" . chunk_split(base64_encode($html_govde)) . "\r\n.";
    if (!smtp_komut($soket, $mesaj, [250], $hata)) {
        fclose($soket);
        return false;
    }

    fwrite($soket, "QUIT\r\n");
    fclose($soket);
    return true;
}

/**
 * 6 haneli BütçeTakip doğrulama e-postasını gönderir.
 *
 * @return array ['ok' => bool, 'mod' => 'smtp'|'test'|'kapali'|'hata', 'mesaj' => string]
 */
function dogrulama_postasi_gonder($eposta, $ad_soyad, $kod) {
    $ayar_hazir = defined('SMTP_KULL') && SMTP_KULL !== '' && defined('SMTP_SIFRE') && SMTP_SIFRE !== '';

    if (!$ayar_hazir) {
        if (function_exists('yerel_ortam_mi') && yerel_ortam_mi()) {
            return [
                'ok'    => true,
                'mod'   => 'test',
                'mesaj' => 'Yerel test modu aktif olduğu için doğrulama kodu ekranda gösterilmektedir.',
            ];
        }
        return [
            'ok'    => false,
            'mod'   => 'kapali',
            'mesaj' => 'E-posta gönderim ayarları (posta_ayar.php) sunucuda henüz tanımlanmamış.',
        ];
    }

    $guvenli_ad = htmlspecialchars((string)$ad_soyad, ENT_QUOTES, 'UTF-8');
    $konu       = 'BütçeTakip — E-posta Doğrulama Kodunuz: ' . $kod;

    $html = '<!DOCTYPE html><html lang="tr"><body style="margin:0;padding:24px;background:#f4f1ea;font-family:Arial,sans-serif;color:#1a221e">'
          . '<div style="max-width:480px;margin:0 auto;background:#fdfcfa;border:1px solid #e5dfd3;border-radius:20px;overflow:hidden">'
          . '<div style="background:#1d3e35;color:#fdfcfa;padding:22px 26px">'
          . '<strong style="font-size:18px;letter-spacing:.04em">BÜTÇETAKİP ✦</strong>'
          . '<p style="margin:4px 0 0;font-size:12px;color:#cfe0d9">E-posta Doğrulama Kodu</p>'
          . '</div>'
          . '<div style="padding:26px">'
          . '<p style="margin:0 0 12px;font-size:15px">Merhaba <strong>' . $guvenli_ad . '</strong>,</p>'
          . '<p style="margin:0 0 18px;font-size:14px;color:#4f5c55;line-height:1.55">BütçeTakip hesabınızı oluşturmak için aşağıdaki 6 haneli doğrulama kodunu ekrana girin. Bu kod <strong>10 dakika</strong> boyunca geçerlidir.</p>'
          . '<div style="text-align:center;margin:20px 0;padding:18px;background:#f4f1ea;border:1px dashed #c46d46;border-radius:14px">'
          . '<span style="font-family:Consolas,monospace;font-size:32px;font-weight:700;letter-spacing:8px;color:#1d3e35">' . $kod . '</span>'
          . '</div>'
          . '<p style="margin:18px 0 0;font-size:12px;color:#647068">Bu işlemi siz başlatmadıysanız bu e-postayı güvenle yok sayabilirsiniz.</p>'
          . '</div></div></body></html>';

    $hata = '';
    if (smtp_posta_gonder($eposta, $konu, $html, $hata)) {
        return ['ok' => true, 'mod' => 'smtp', 'mesaj' => 'Doğrulama kodu e-posta adresinize gönderildi.'];
    }

    return ['ok' => false, 'mod' => 'hata', 'mesaj' => $hata];
}
