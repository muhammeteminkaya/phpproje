<?php
/**
 * BütçeTakip — Giriş ve Kayıt Ekranı (giris.php)
 *
 * Aynı sayfada iki sekme vardır:
 *   - Giriş yap  (giris.php)           → islem=giris
 *   - Kayıt ol   (giris.php?mod=kayit) → islem=kayit (6 haneli e-posta doğrulama koduyla!)
 *
 * Ayrıca her iki sekmede Google OAuth 2.0 ("Google ile Giriş Yap / Kayıt Ol") düğmesi bulunur.
 * Yeni Google kayıtları da `google_callback.php` üzerinden 6 haneli doğrulama koduna yönlendirilir.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/posta.php';

// Zaten giriş yapılmışsa ana panele yönlendir
if (!empty($_SESSION['kullanici_id'])) {
    header('Location: index.php');
    exit;
}

$mod     = (isset($_GET['mod']) && $_GET['mod'] === 'kayit') ? 'kayit' : 'giris';
$hata    = '';
$hatalar = [];
$deger   = ['kullanici_adi' => '', 'ad_soyad' => '', 'eposta' => '', 'aylik_maas' => '', 'aylik_limit' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $islem = $_POST['islem'] ?? 'giris';

    /* ------------------------- GİRİŞ ------------------------- */
    if ($islem === 'giris') {
        $mod = 'giris';
        $deger['kullanici_adi'] = trim($_POST['kullanici_adi'] ?? '');
        $sifre = $_POST['sifre'] ?? '';

        if ($deger['kullanici_adi'] === '' || $sifre === '') {
            $hata = 'Kullanıcı adı ve şifre boş bırakılamaz.';
        } else {
            $id = kullanici_dogrula($deger['kullanici_adi'], $sifre);
            if ($id !== null) {
                session_regenerate_id(true);
                $_SESSION['kullanici_id'] = $id;
                header('Location: index.php?hosgeldin=1');
                exit;
            }
            $hata = 'Kullanıcı adı veya şifre hatalı.';
        }
    }

    /* ------------------------- KAYIT (6 Haneli E-posta Doğrulamalı) ------------------------- */
    if ($islem === 'kayit') {
        $mod = 'kayit';
        foreach ($deger as $alan => $v) {
            $deger[$alan] = trim($_POST[$alan] ?? '');
        }
        $deger['kullanici_adi'] = mb_strtolower($deger['kullanici_adi'], 'UTF-8');
        $deger['eposta']        = mb_strtolower($deger['eposta'], 'UTF-8');
        $sifre        = $_POST['sifre'] ?? '';
        $sifre_tekrar = $_POST['sifre_tekrar'] ?? '';
        $maas         = tutar_coz($deger['aylik_maas']);
        $limit        = tutar_coz($deger['aylik_limit']);

        if ($deger['ad_soyad'] === '') {
            $hatalar['ad_soyad'] = 'Ad soyad boş bırakılamaz.';
        } elseif (mb_strlen($deger['ad_soyad'], 'UTF-8') < 2 || mb_strlen($deger['ad_soyad'], 'UTF-8') > 60) {
            $hatalar['ad_soyad'] = 'Ad soyad 2–60 karakter olmalı.';
        }

        if ($deger['kullanici_adi'] === '') {
            $hatalar['kullanici_adi'] = 'Kullanıcı adı boş bırakılamaz.';
        } elseif (!preg_match('/^[a-z0-9_]{3,30}$/', $deger['kullanici_adi'])) {
            $hatalar['kullanici_adi'] = '3–30 karakter; yalnızca küçük harf (a-z), rakam ve _ kullanın.';
        } elseif (kullanici_adi_var_mi($deger['kullanici_adi'])) {
            $hatalar['kullanici_adi'] = 'Bu kullanıcı adı alınmış, başka bir tane deneyin.';
        }

        // E-posta artık ZORUNLU (doğrulama kodu bu adrese gider)
        if ($deger['eposta'] === '') {
            $hatalar['eposta'] = 'Doğrulama kodu gönderebilmemiz için e-posta adresi zorunludur.';
        } elseif (!filter_var($deger['eposta'], FILTER_VALIDATE_EMAIL)) {
            $hatalar['eposta'] = 'Geçerli bir e-posta adresi girin.';
        } elseif (eposta_var_mi($deger['eposta'])) {
            $hatalar['eposta'] = 'Bu e-posta adresi zaten kayıtlı. Giriş yapmayı deneyin.';
        }

        if ($deger['aylik_maas'] === '') {
            $hatalar['aylik_maas'] = 'Aylık gelirinizi (maaş) girin.';
        } elseif (!is_numeric($maas) || (float)$maas < 0) {
            $hatalar['aylik_maas'] = 'Maaş sıfır veya pozitif bir sayı olmalı.';
        }

        if ($deger['aylik_limit'] !== '' && (!is_numeric($limit) || (float)$limit < 0)) {
            $hatalar['aylik_limit'] = 'Limit pozitif bir sayı olmalı (veya boş bırakın).';
        }

        if (mb_strlen($sifre, 'UTF-8') < 4) {
            $hatalar['sifre'] = 'Şifre en az 4 karakter olmalı.';
        } elseif ($sifre !== $sifre_tekrar) {
            $hatalar['sifre_tekrar'] = 'Şifreler birbiriyle uyuşmuyor.';
        }

        if (empty($hatalar)) {
            $limit_degeri = $deger['aylik_limit'] === '' ? round((float)$maas * 0.8, 2) : (float)$limit;

            // Kullanıcıyı henüz `kullanicilar` tablosuna eklemeden geçici doğrulama kaydı oluştur
            $aday_veri = [
                'kullanici_adi' => $deger['kullanici_adi'],
                'ad_soyad'      => $deger['ad_soyad'],
                'eposta'        => $deger['eposta'],
                'sifre_hash'    => password_hash($sifre, PASSWORD_DEFAULT),
                'aylik_maas'    => round((float)$maas, 2),
                'aylik_limit'   => round($limit_degeri, 2),
            ];

            $otp = dogrulama_olustur($deger['eposta'], 'normal', $aday_veri);
            $gonderim = dogrulama_postasi_gonder($deger['eposta'], $deger['ad_soyad'], $otp['kod']);

            if (!$gonderim['ok']) {
                $hatalar['genel'] = 'Doğrulama e-postası gönderilemedi: ' . $gonderim['mesaj'];
            } else {
                $_SESSION['dogrulama_token'] = $otp['token'];
                if ($gonderim['mod'] === 'test') {
                    $_SESSION['test_dogrulama_kodu'] = $otp['kod'];
                } else {
                    unset($_SESSION['test_dogrulama_kodu']);
                }
                header('Location: dogrula.php');
                exit;
            }
        }
    }
}

/** Kayıt formunda alanın altına hata mesajı basar. */
function kayit_hatasi($hatalar, $alan) {
    return isset($hatalar[$alan]) ? '<span class="alan-hata">' . guvenli($hatalar[$alan]) . '</span>' : '';
}

// Sol paneldeki özlü finans sözleri: her açılışta rastgele biri
$sozler = [
    ['Küçük masraflara dikkat edin; küçük bir delik koca bir gemiyi batırır.', 'Benjamin Franklin'],
    ['Bütçe, paraya nereye gideceğini söylemektir; nereye gittiğini merak etmek değil.', 'Dave Ramsey'],
    ['Zengin olmak kazandığınla değil, elinde tuttuğunla ilgilidir.', 'Halk sözü'],
    ['Ölçemediğin şeyi yönetemezsin.', 'Peter Drucker'],
    ['Damlaya damlaya göl olur.', 'Atasözü'],
];
$soz = $sozler[array_rand($sozler)];

// Google OAuth SVG logosu
$google_svg = '<svg viewBox="0 0 24 24" aria-hidden="true">'
    . '<path fill="#EA4335" d="M12 10.2v3.9h5.5c-.2 1.2-1.4 3.5-5.5 3.5-3.3 0-6-2.7-6-6.1s2.7-6.1 6-6.1c1.9 0 3.2.8 3.9 1.5l2.7-2.6C16.9 2.7 14.7 1.8 12 1.8 6.4 1.8 1.9 6.3 1.9 11.9S6.4 22 12 22c6.9 0 11.5-4.9 11.5-11.7 0-.8-.1-1.4-.2-2H12z"/>'
    . '<path fill="#34A853" d="M3.1 7.3l3.2 2.4c.9-2.2 3-3.8 5.7-3.8 1.9 0 3.2.8 3.9 1.5l2.7-2.6C16.9 2.7 14.7 1.8 12 1.8 8 1.8 4.6 4.1 3.1 7.3z"/>'
    . '<path fill="#FBBC05" d="M12 22c2.6 0 4.8-.9 6.4-2.4l-3.1-2.5c-.9.6-2 1-3.3 1-2.6 0-4.8-1.7-5.6-4.1l-3.2 2.5C4.7 19.7 8.1 22 12 22z"/>'
    . '<path fill="#4285F4" d="M23.5 10.3H12v3.9h6.5c-.3 1.4-1.1 2.6-2.2 3.3l3.1 2.5c1.8-1.7 2.9-4.1 2.9-7.1 0-.9-.1-1.8-.3-2.6z"/>'
    . '</svg>';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $mod === 'kayit' ? 'Kayıt ol' : 'Giriş yap' ?> — BütçeTakip</title>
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

    <!-- SOL: Derin Çam Yeşili Marka, Kemer Vitrin Kartı ve Özlü Söz -->
    <section class="giris-marka" aria-hidden="true">
        <div class="giris-marka-ust">
            <span class="logo-isaret">B</span>
            <span>BütçeTakip</span>
            <span style="color:#e6a07d">✦</span>
        </div>

        <div>
            <h1 class="giris-manset">
                Her kuruşun<br>
                sakin bir <em>planı</em> var.
            </h1>
            <p style="margin-top:12px;max-width:410px;font-size:14.5px;color:rgba(244,241,234,.75)">
                Harcamalarını düzenli takip et, birikim hedeflerini ay ay gör ve bütçenin kontrolünü elinde tut.
            </p>
        </div>

        <!-- Kemer Çerçeveli Mini Kavanoz Vitrini -->
        <div class="giris-vitrin">
            <div class="vitrin-ust">
                <span>Bütçe Önizleme</span>
                <span>✦ Plan Dengeli</span>
            </div>
            <div class="vitrin-kavanozlar">
                <div class="vitrin-kavanoz">
                    <div class="vitrin-kemer"><i style="height:68%;background:#e6a07d"></i></div>
                    <span>Kira</span>
                    <strong>%68</strong>
                </div>
                <div class="vitrin-kavanoz">
                    <div class="vitrin-kemer"><i style="height:44%;background:#7c9689"></i></div>
                    <span>Market</span>
                    <strong>%44</strong>
                </div>
                <div class="vitrin-kavanoz">
                    <div class="vitrin-kemer"><i style="height:82%;background:#d8c3b6"></i></div>
                    <span>Birikim</span>
                    <strong>%82</strong>
                </div>
            </div>
        </div>

        <!-- Rastgele Özlü Finans Sözü -->
        <blockquote class="giris-soz">
            “<?= guvenli($soz[0]) ?>”
            <cite>— <?= guvenli($soz[1]) ?></cite>
        </blockquote>
    </section>

    <!-- SAĞ: Giriş / Kayıt Kartı (Google + E-posta Doğrulamalı Kayıt) -->
    <section class="giris-form-alani">
        <button type="button" class="tema-dugme-kose" onclick="temaDegistir()" title="Gece / gündüz">
            <span class="tema-ikon-gunduz">☾ Gece</span><span class="tema-ikon-gece">☀ Gündüz</span>
        </button>

        <div class="giris-kutu <?= ($hata || $hatalar) ? 'salla' : '' ?> <?= $mod === 'kayit' ? 'genis' : '' ?>">

            <nav class="sekmeler" aria-label="Giriş veya kayıt seçimi">
                <a href="giris.php" class="sekme <?= $mod === 'giris' ? 'aktif' : '' ?>">Giriş yap</a>
                <a href="giris.php?mod=kayit" class="sekme <?= $mod === 'kayit' ? 'aktif' : '' ?>">Kayıt ol</a>
            </nav>

            <?php if (isset($_GET['google_eksik'])): ?>
                <div class="bildirim bildirim-bilgi">
                    Google ile giriş için sunucuda <code>google_ayar.php</code> dosyasını (<code>google_ayar.ornek.php</code> şablonundan) tanımlamanız gerekiyor.
                </div>
            <?php elseif (isset($_GET['google_hata'])): ?>
                <div class="bildirim bildirim-hata">
                    Google doğrulaması tamamlanamadı. Lütfen tekrar deneyin veya e-posta ile devam edin.
                </div>
            <?php endif; ?>

            <?php if ($mod === 'giris'): ?>
                <!-- ===================== GİRİŞ FORMU ===================== -->
                <h2 class="giris-baslik">Tekrar hoş geldin.</h2>
                <p class="giris-alt-aciklama">Hesabına giriş yaparak bütçe defterine devam et.</p>

                <?php if (isset($_GET['cikis'])): ?>
                    <div class="bildirim bildirim-bilgi">Güvenli şekilde çıkış yaptın.</div>
                <?php elseif (isset($_GET['gerekli'])): ?>
                    <div class="bildirim bildirim-bilgi">Bu sayfayı görmek için önce giriş yapmalısın.</div>
                <?php endif; ?>

                <?php if ($hata): ?>
                    <div class="bildirim bildirim-hata"><?= guvenli($hata) ?></div>
                <?php endif; ?>

                <a href="google_giris.php" class="google-btn">
                    <?= $google_svg ?>
                    <span>Google ile Giriş Yap</span>
                </a>

                <div class="veya-ayirici">veya kullanıcı adınla</div>

                <form method="POST" action="giris.php" novalidate>
                    <input type="hidden" name="islem" value="giris">

                    <label class="alan">
                        <span class="alan-etiket">Kullanıcı adı</span>
                        <input type="text" name="kullanici_adi" class="girdi" autocomplete="username"
                               placeholder="kullanici_adiniz" value="<?= guvenli($deger['kullanici_adi']) ?>" autofocus>
                    </label>

                    <label class="alan">
                        <span class="alan-etiket">Şifre</span>
                        <span class="sifre-sarmal">
                            <input type="password" name="sifre" class="girdi" autocomplete="current-password" placeholder="••••">
                            <button type="button" class="sifre-goster">Göster</button>
                        </span>
                    </label>

                    <button type="submit" class="dugme dugme-ana dugme-genis">Giriş yap →</button>
                </form>

                <p class="kucuk-not" style="text-align:center">
                    Henüz hesabın yok mu? <a href="giris.php?mod=kayit" class="ince-baglanti">Doğrulamalı kayıt ol</a>
                </p>

            <?php else: ?>
                <!-- ===================== KAYIT FORMU ===================== -->
                <h2 class="giris-baslik">Yeni bir hesap aç.</h2>
                <p class="giris-alt-aciklama">Kayıt sonrası e-postana 6 haneli doğrulama kodu gönderilir.</p>

                <?php if ($hatalar): ?>
                    <div class="bildirim bildirim-hata">
                        <?= isset($hatalar['genel']) ? guvenli($hatalar['genel']) : count($hatalar) . ' alanda düzeltme gerekiyor.' ?>
                    </div>
                <?php endif; ?>

                <a href="google_giris.php" class="google-btn">
                    <?= $google_svg ?>
                    <span>Google ile Kayıt Ol</span>
                </a>

                <div class="veya-ayirici">veya e-posta doğrulamasıyla</div>

                <form method="POST" action="giris.php?mod=kayit" novalidate>
                    <input type="hidden" name="islem" value="kayit">

                    <label class="alan <?= isset($hatalar['ad_soyad']) ? 'hatali' : '' ?>">
                        <span class="alan-etiket">Ad soyad <i>*</i></span>
                        <input type="text" name="ad_soyad" class="girdi" maxlength="60" autocomplete="name"
                               value="<?= guvenli($deger['ad_soyad']) ?>" autofocus>
                        <?= kayit_hatasi($hatalar, 'ad_soyad') ?>
                    </label>

                    <div class="alan-ikili">
                        <label class="alan <?= isset($hatalar['kullanici_adi']) ? 'hatali' : '' ?>">
                            <span class="alan-etiket">Kullanıcı adı <i>*</i></span>
                            <input type="text" name="kullanici_adi" class="girdi" maxlength="30" autocomplete="username"
                                   placeholder="ornek_ad" value="<?= guvenli($deger['kullanici_adi']) ?>">
                            <?= kayit_hatasi($hatalar, 'kullanici_adi') ?>
                        </label>

                        <label class="alan <?= isset($hatalar['eposta']) ? 'hatali' : '' ?>">
                            <span class="alan-etiket">E-posta (kod için) <i>*</i></span>
                            <input type="email" name="eposta" class="girdi" maxlength="120" autocomplete="email"
                                   placeholder="ad@gmail.com" value="<?= guvenli($deger['eposta']) ?>">
                            <?= kayit_hatasi($hatalar, 'eposta') ?>
                        </label>
                    </div>

                    <div class="alan-ikili">
                        <label class="alan <?= isset($hatalar['aylik_maas']) ? 'hatali' : '' ?>">
                            <span class="alan-etiket">Aylık maaş <i>*</i></span>
                            <span class="tutar-sarmal">
                                <input type="text" name="aylik_maas" class="girdi girdi-tutar" inputmode="decimal"
                                       placeholder="0" value="<?= guvenli($deger['aylik_maas']) ?>">
                                <span class="tutar-birim">₺</span>
                            </span>
                            <?= kayit_hatasi($hatalar, 'aylik_maas') ?>
                        </label>

                        <label class="alan <?= isset($hatalar['aylik_limit']) ? 'hatali' : '' ?>">
                            <span class="alan-etiket">Harcama limiti <small>(boşsa %80)</small></span>
                            <span class="tutar-sarmal">
                                <input type="text" name="aylik_limit" class="girdi girdi-tutar" inputmode="decimal"
                                       placeholder="0" value="<?= guvenli($deger['aylik_limit']) ?>">
                                <span class="tutar-birim">₺</span>
                            </span>
                            <?= kayit_hatasi($hatalar, 'aylik_limit') ?>
                        </label>
                    </div>

                    <div class="alan-ikili">
                        <label class="alan <?= isset($hatalar['sifre']) ? 'hatali' : '' ?>">
                            <span class="alan-etiket">Şifre <i>*</i></span>
                            <span class="sifre-sarmal">
                                <input type="password" name="sifre" class="girdi" autocomplete="new-password">
                                <button type="button" class="sifre-goster">Göster</button>
                            </span>
                            <?= kayit_hatasi($hatalar, 'sifre') ?>
                        </label>

                        <label class="alan <?= isset($hatalar['sifre_tekrar']) ? 'hatali' : '' ?>">
                            <span class="alan-etiket">Şifre tekrar <i>*</i></span>
                            <input type="password" name="sifre_tekrar" class="girdi" autocomplete="new-password">
                            <?= kayit_hatasi($hatalar, 'sifre_tekrar') ?>
                        </label>
                    </div>

                    <button type="submit" class="dugme dugme-ana dugme-genis">Doğrulama kodu gönder →</button>
                </form>

                <p class="kucuk-not" style="text-align:center">
                    Zaten hesabın var mı? <a href="giris.php" class="ince-baglanti">Giriş yap</a>
                </p>
            <?php endif; ?>
        </div>
    </section>

</div>

<script>
function temaDegistir() {
    var gece = document.documentElement.classList.toggle('gece');
    localStorage.setItem('tema', gece ? 'gece' : 'gunduz');
}
document.querySelectorAll('.sifre-goster').forEach(function (dugme) {
    dugme.addEventListener('click', function () {
        var alan = dugme.previousElementSibling;
        var gizli = alan.type === 'password';
        alan.type = gizli ? 'text' : 'password';
        dugme.textContent = gizli ? 'Gizle' : 'Göster';
    });
});
</script>
</body>
</html>
