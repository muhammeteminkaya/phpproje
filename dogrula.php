<?php
/**
 * BütçeTakip — 6 Haneli E-posta Doğrulama Ekranı (dogrula.php)
 *
 * Hem normal kayıt hem de Google ile ilk kez kayıt akışında kullanılır.
 * Kullanıcı doğru 6 haneli kodu girene kadar `kullanicilar` tablosunda
 * kalıcı hesap OLUŞTURULMAZ.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/posta.php';

if (!empty($_SESSION['kullanici_id'])) {
    header('Location: index.php');
    exit;
}

$token = $_SESSION['dogrulama_token'] ?? '';
$kayit = $token !== '' ? dogrulama_getir($token) : null;

if (!$kayit) {
    unset($_SESSION['dogrulama_token'], $_SESSION['test_dogrulama_kodu']);
    header('Location: giris.php?mod=kayit');
    exit;
}

$hata  = '';
$bilgi = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $islem = $_POST['islem'] ?? 'onayla';

    if (!csrf_dogrula($_POST['csrf'] ?? '')) {
        $hata = 'Oturum doğrulanamadı. Sayfayı yenileyip tekrar deneyin.';
    } elseif ($islem === 'tekrar') {
        $res = dogrulama_yeniden_gonder($token);
        if (!$res['ok']) {
            $hata = $res['hata'];
        } else {
            $gonderim = dogrulama_postasi_gonder($res['eposta'], $res['ad_soyad'], $res['kod']);
            if ($gonderim['ok']) {
                $bilgi = 'Yeni 6 haneli doğrulama kodu gönderildi.';
                if ($gonderim['mod'] === 'test') {
                    $_SESSION['test_dogrulama_kodu'] = $res['kod'];
                } else {
                    unset($_SESSION['test_dogrulama_kodu']);
                }
            } else {
                $hata = 'E-posta gönderilemedi: ' . $gonderim['mesaj'];
            }
        }
        $kayit = dogrulama_getir($token);
    } elseif ($islem === 'onayla') {
        $girilen = trim($_POST['kod'] ?? '');
        if ($girilen === '' && isset($_POST['hane']) && is_array($_POST['hane'])) {
            $girilen = implode('', $_POST['hane']);
        }
        $sonuc = dogrulama_onayla($token, $girilen);
        if ($sonuc['ok']) {
            unset($_SESSION['dogrulama_token'], $_SESSION['test_dogrulama_kodu']);
            session_regenerate_id(true);
            $_SESSION['kullanici_id'] = (int)$sonuc['kullanici_id'];
            header('Location: index.php?yeni_hesap=1');
            exit;
        }
        $hata  = $sonuc['hata'];
        $kayit = dogrulama_getir($token);
    }
}

$kalan_saniye   = $kayit ? max(0, strtotime($kayit['son_gecerlilik']) - time()) : 0;
$bekleme_saniye = $kayit ? max(0, 60 - (time() - strtotime($kayit['son_gonderim']))) : 0;
$test_kodu      = (yerel_ortam_mi() && !empty($_SESSION['test_dogrulama_kodu'])) ? $_SESSION['test_dogrulama_kodu'] : '';
$eposta_mask    = $kayit ? $kayit['eposta'] : '';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>E-posta Doğrulama — BütçeTakip</title>
    <script>
        if (localStorage.getItem('tema') === 'gece') document.documentElement.classList.add('gece');
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/style.css?v=<?= filemtime(__DIR__ . '/assets/style.css') ?>">
</head>
<body class="giris-sayfasi">

<div class="giris-cerceve">

    <!-- SOL PANEL -->
    <section class="giris-marka" aria-hidden="true">
        <div class="giris-marka-ust">
            <span class="logo-isaret">B</span>
            <span>BütçeTakip</span>
            <span style="color:#e6a07d">✦</span>
        </div>

        <div>
            <h1 class="giris-manset">
                Son bir adım:<br>
                hesabını <em>doğrula</em>.
            </h1>
            <p style="margin-top:12px;max-width:410px;font-size:14.5px;color:rgba(244,241,234,.75)">
                Güvenliğin için e-posta adresine gönderilen 6 haneli tek kullanımlık kod onaylanana kadar hesabın aktifleşmez.
            </p>
        </div>

        <blockquote class="giris-soz">
            “Güvenlik, tasarrufun ilk kuralıdır; önce koru, sonra büyüt.”
            <cite>— BütçeTakip</cite>
        </blockquote>
    </section>

    <!-- SAĞ: 6 Haneli OTP Kartı -->
    <section class="giris-form-alani">
        <button type="button" class="tema-dugme-kose" onclick="temaDegistir()">
            <span class="tema-ikon-gunduz">☾ Gece</span><span class="tema-ikon-gece">☀ Gündüz</span>
        </button>

        <div class="giris-kutu <?= $hata ? 'salla' : '' ?>">
            <span class="ust-etiket">✦ Güvenlik Doğrulaması (<?= ($kayit && $kayit['kayit_tipi'] === 'google') ? 'Google Kayıt' : 'E-posta Kayıt' ?>)</span>
            <h2 class="giris-baslik">6 haneli kodu gir.</h2>
            <p class="giris-alt-aciklama">
                <strong><?= guvenli($eposta_mask) ?></strong> adresine gönderdiğimiz doğrulama kodunu aşağıya yaz.
            </p>

            <?php if ($test_kodu !== ''): ?>
                <div class="test-kod-bant">
                    Yerel test modu (SMTP tanımlı değil) — Kodun:
                    <strong><?= guvenli($test_kodu) ?></strong>
                </div>
            <?php endif; ?>

            <?php if ($bilgi): ?>
                <div class="bildirim bildirim-basari"><?= guvenli($bilgi) ?></div>
            <?php endif; ?>
            <?php if ($hata): ?>
                <div class="bildirim bildirim-hata"><?= guvenli($hata) ?></div>
            <?php endif; ?>

            <form method="POST" action="dogrula.php" id="otpForm" novalidate>
                <input type="hidden" name="islem" value="onayla">
                <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                <input type="hidden" name="kod" id="tamKod" value="">

                <div class="otp-kutular" role="group" aria-label="6 haneli doğrulama kodu">
                    <?php for ($i = 0; $i < 6; $i++): ?>
                        <input type="text" name="hane[]" class="otp-kutu" inputmode="numeric" maxlength="1"
                               pattern="[0-9]" autocomplete="<?= $i === 0 ? 'one-time-code' : 'off' ?>"
                               aria-label="<?= ($i + 1) ?>. hane" <?= $i === 0 ? 'autofocus' : '' ?>>
                    <?php endfor; ?>
                </div>

                <div class="otp-meta">
                    <span>Kalan süre: <strong id="sureSayac">--:--</strong></span>
                    <span>Maks. <?= max(0, 5 - (int)($kayit['deneme_sayisi'] ?? 0)) ?> deneme hakkı</span>
                </div>

                <button type="submit" class="dugme dugme-ana dugme-genis">Doğrula ve hesabı aç →</button>
            </form>

            <form method="POST" action="dogrula.php" style="margin-top:-6px">
                <input type="hidden" name="islem" value="tekrar">
                <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                <button type="submit" class="dugme dugme-cizgi dugme-genis" id="tekrarBtn" <?= $bekleme_saniye > 0 ? 'disabled' : '' ?>>
                    <?= $bekleme_saniye > 0 ? 'Tekrar gönder (' . $bekleme_saniye . ' sn)' : '↻ Kodu tekrar gönder' ?>
                </button>
            </form>

            <p class="kucuk-not" style="text-align:center">
                Yanlış e-posta mı yazdın? <a href="giris.php?mod=kayit" class="ince-baglanti">Kayıt ekranına dön</a>
            </p>
        </div>
    </section>

</div>

<script>
function temaDegistir() {
    var gece = document.documentElement.classList.toggle('gece');
    localStorage.setItem('tema', gece ? 'gece' : 'gunduz');
}

(function () {
    var kutular = Array.from(document.querySelectorAll('.otp-kutu'));
    var tamKod  = document.getElementById('tamKod');
    var form    = document.getElementById('otpForm');

    function birlestir() {
        tamKod.value = kutular.map(function (k) { return k.value.replace(/\D/g, ''); }).join('');
    }

    kutular.forEach(function (kutu, idx) {
        kutu.addEventListener('input', function () {
            kutu.value = kutu.value.replace(/\D/g, '').slice(0, 1);
            if (kutu.value && idx < kutular.length - 1) {
                kutular[idx + 1].focus();
            }
            birlestir();
        });
        kutu.addEventListener('keydown', function (e) {
            if (e.key === 'Backspace' && !kutu.value && idx > 0) {
                kutular[idx - 1].focus();
            }
        });
        kutu.addEventListener('paste', function (e) {
            var yazi = (e.clipboardData || window.clipboardData).getData('text').replace(/\D/g, '').slice(0, 6);
            if (yazi.length) {
                e.preventDefault();
                yazi.split('').forEach(function (c, j) { if (kutular[j]) kutular[j].value = c; });
                birlestir();
                var son = Math.min(yazi.length, kutular.length) - 1;
                if (son >= 0) kutular[son].focus();
            }
        });
    });

    form.addEventListener('submit', birlestir);

    // 10 dakikalık geri sayım
    var kalan = <?= (int)$kalan_saniye ?>;
    var sayac = document.getElementById('sureSayac');
    function guncelleSure() {
        if (kalan <= 0) {
            sayac.textContent = 'Süre doldu';
            return;
        }
        var dk = Math.floor(kalan / 60);
        var sn = kalan % 60;
        sayac.textContent = dk + ':' + String(sn).padStart(2, '0');
        kalan--;
        setTimeout(guncelleSure, 1000);
    }
    guncelleSure();

    // 60 saniyelik tekrar gönder geri sayımı
    var bekle = <?= (int)$bekleme_saniye ?>;
    var tekrarBtn = document.getElementById('tekrarBtn');
    function guncelleBekle() {
        if (bekle <= 0) {
            tekrarBtn.disabled = false;
            tekrarBtn.textContent = '↻ Kodu tekrar gönder';
            return;
        }
        tekrarBtn.disabled = true;
        tekrarBtn.textContent = 'Tekrar gönder (' + bekle + ' sn)';
        bekle--;
        setTimeout(guncelleBekle, 1000);
    }
    if (bekle > 0) guncelleBekle();
})();
</script>
</body>
</html>
