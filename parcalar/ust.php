<?php
/**
 * Ortak sayfa üst kısmı: <head>, sol ince ikon şeridi ve üst durum çubuğu.
 *
 * Kullanmadan önce sayfada şu değişkenler tanımlanmalı:
 *   $sayfa_basligi  → tarayıcı sekmesinde görünecek başlık
 *   $aktif_sayfa    → 'panel' | 'ekle' | 'rapor' | 'profil'
 */

$menu = [
    'panel'  => [
        'adres' => 'index.php',
        'ad'    => 'Panel',
        'ikon'  => '<path d="M3 10.5L12 3l9 7.5"/><path d="M5.5 9.5V20h13V9.5"/>',
    ],
    'ekle'   => [
        'adres' => 'ekle.php',
        'ad'    => 'Ekle',
        'ikon'  => '<circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>',
    ],
    'rapor'  => [
        'adres' => 'rapor.php',
        'ad'    => 'Rapor',
        'ikon'  => '<path d="M4 20h16"/><rect x="6" y="11" width="3" height="6" rx="1"/><rect x="10.5" y="7" width="3" height="10" rx="1"/><rect x="15" y="4" width="3" height="13" rx="1"/>',
    ],
    'profil' => [
        'adres' => 'profil.php',
        'ad'    => 'Profil',
        'ikon'  => '<circle cx="12" cy="8" r="4"/><path d="M4 20c0-3.5 3.6-6 8-6s8 2.5 8 6"/>',
    ],
];

$bas_harf = mb_strtoupper(mb_substr($aktif_kullanici['gorunen_ad'], 0, 1, 'UTF-8'), 'UTF-8');

// Üst durum çubuğu için hızlı kumbara / limit özeti
$ust_hedef_tutar   = max(1, (float)($aktif_kullanici['hedef_tutar'] ?? 30000));
$ust_hedef_biriken = max(0, (float)($aktif_kullanici['hedef_biriken'] ?? 0));
$ust_birikim_yuzde = min(100, (int)round(($ust_hedef_biriken / $ust_hedef_tutar) * 100));
$ust_limit_bilgi   = number_format((float)($aktif_kullanici['aylik_limit'] ?? 0), 0, ',', '.') . ' ₺';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= guvenli($sayfa_basligi) ?> — BütçeTakip</title>
    <script>
        if (localStorage.getItem('tema') === 'gece') document.documentElement.classList.add('gece');
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/style.css?v=<?= filemtime(__DIR__ . '/../assets/style.css') ?>">
</head>
<body>

<div class="duzen">

    <!-- SOL İNCE İKON ŞERİDİ -->
    <aside class="yan-menu" aria-label="Ana menü">
        <a href="index.php" class="marka-kapak" title="BütçeTakip Panel">
            <span class="logo-isaret">B</span>
            <span class="marka-kisa">Bütçe</span>
        </a>

        <nav class="menu-listesi">
            <?php foreach ($menu as $anahtar => $oge): ?>
                <a href="<?= $oge['adres'] ?>" class="menu-oge <?= $aktif_sayfa === $anahtar ? 'aktif' : '' ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <?= $oge['ikon'] ?>
                    </svg>
                    <span><?= guvenli($oge['ad']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="menu-alt">
            <button type="button" class="yan-ikon-dugme" onclick="temaDegistir()" title="Gece / Gündüz modu" aria-label="Tema değiştir">
                <span class="tema-ikon-gunduz">☾</span>
                <span class="tema-ikon-gece">☀</span>
            </button>
            <a href="cikis.php" class="yan-ikon-dugme cikis" title="Güvenli çıkış yap" aria-label="Çıkış yap">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>
                </svg>
            </a>
        </div>
    </aside>

    <!-- SAĞ İÇERİK ÇERÇEVESİ -->
    <div class="icerik-cerceve">

        <!-- ÜST DURUM ÇUBUĞU -->
        <header class="ust-bar">
            <div class="ust-bar-sol">
                <span>BütçeTakip</span>
                <span class="ust-bar-yildiz" aria-hidden="true">✦</span>
            </div>

            <div class="ust-bar-orta">
                <span><span class="ust-bar-yildiz">✦</span> <strong>%<?= $ust_birikim_yuzde ?></strong> birikim hedefi</span>
                <span class="ust-nokta">·</span>
                <span>Aylık limit <strong><?= guvenli($ust_limit_bilgi) ?></strong></span>
            </div>

            <div class="ust-bar-sag">
                <span class="ust-tarih"><?= guvenli(tarih_formati(date('Y-m-d'))) ?></span>
                <a href="profil.php" class="avatar-hap" title="Profil & Maaş ayarları">
                    <span class="avatar"><?= guvenli($bas_harf) ?></span>
                    <span><?= guvenli($aktif_kullanici['ilk_ad']) ?></span>
                </a>
                <a href="ekle.php" class="dugme dugme-ana" style="padding:7px 14px;font-size:12px">+ Yeni kayıt</a>
            </div>
        </header>

        <!-- ANA ALAN -->
        <main class="ana-alan">
