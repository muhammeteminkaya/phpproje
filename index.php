<?php
/**
 * BütçeTakip — Ana Panel (index.php)
 *
 * Botanik Finans arayüzü ile:
 *   - Koyu çam yeşili interaktif Bütçe & Kumbara Kokpiti (aylık birikim kaydırıcısı + canlı SVG hedef çizgisi + kemer dolum)
 *   - 4'lü birleşik sparkline KPI bandı (Maaş/Kalan, Dönem Gideri, Ödenen, Harcamasız Gün / Bekleyen) + limit çubuğu
 *   - En çok harcanan 4 kategori için kemerli dolum kavanozları + Yaklaşan ödemeler
 *   - Hap (pill) dönem & durum filtreli Kayıt Defteri (MySQL PDO arama, filtre, beyaz listeli sıralama, sabit gider, CSV, düzenle/sil)
 */

require_once 'auth.php';

/* ---------- POST İŞLEMLERİ ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['islem'])) {
    if (!csrf_dogrula($_POST['csrf'] ?? '')) {
        header('Location: index.php?hata=oturum');
        exit;
    }

    $islem = $_POST['islem'];

    if ($islem === 'sifirla') {
        ornek_verileri_yukle($kullanici_id, $kullanici_adi);
        header('Location: index.php?sifirlandi=1');
        exit;
    }

    if ($islem === 'tekrarlayan_aktar') {
        $hedef_ay = trim($_POST['hedef_ay'] ?? date('Y-m'));
        if (!preg_match('/^\d{4}-\d{2}$/', $hedef_ay)) {
            $hedef_ay = date('Y-m');
        }
        $eklenen = tekrarlayan_giderleri_aktar($kullanici_id, $hedef_ay);
        header('Location: index.php?aktarildi=' . (int)$eklenen . '&ay=' . urlencode($hedef_ay));
        exit;
    }

    if ($islem === 'kumbara_guncelle') {
        $mevcut_ad      = $aktif_kullanici['hedef_ad'] ?? 'Yeni Bilgisayar & Birikim';
        $mevcut_hedef   = (float)($aktif_kullanici['hedef_tutar'] ?? 30000);
        $mevcut_biriken = (float)($aktif_kullanici['hedef_biriken'] ?? 0);

        if (isset($_POST['hizli_ekle'])) {
            $ek = (float)tutar_coz($_POST['hizli_ekle']);
            $yeni_biriken = max(0, $mevcut_biriken + $ek);
            kumbara_guncelle($kullanici_id, $mevcut_ad, $mevcut_hedef, $yeni_biriken);
        } else {
            $yeni_ad      = trim($_POST['hedef_ad'] ?? '') ?: $mevcut_ad;
            $yeni_hedef   = (float)tutar_coz($_POST['hedef_tutar'] ?? $mevcut_hedef);
            $yeni_biriken = (float)tutar_coz($_POST['hedef_biriken'] ?? $mevcut_biriken);
            if ($yeni_hedef <= 0) {
                $yeni_hedef = $mevcut_hedef;
            }
            kumbara_guncelle($kullanici_id, mb_substr($yeni_ad, 0, 80, 'UTF-8'), $yeni_hedef, max(0, $yeni_biriken));
        }

        $donus_ay = isset($_POST['ay']) && $_POST['ay'] !== '' ? '&ay=' . urlencode($_POST['ay']) : '';
        header('Location: index.php?kumbara=1' . $donus_ay);
        exit;
    }
}

/* ---------- Verileri veritabanından al ---------- */
$tum_kayitlar = kayitlari_getir($kullanici_id);
$ay_listesi   = mevcut_aylar($tum_kayitlar);
$siralamalar  = siralama_secenekleri();

/* ---------- GET: Dönem (Ay), Filtre, Arama ve Sıralama ---------- */
$secili_ay = isset($_GET['ay']) ? trim($_GET['ay']) : 'tumu';
if ($secili_ay !== 'tumu' && !preg_match('/^\d{4}-\d{2}$/', $secili_ay)) {
    $secili_ay = 'tumu';
}

$donem_kayitlari = kayitlari_filtrele($kullanici_id, '', '', '', $secili_ay, 'tarih_azalan');

$filtre_kategori = isset($_GET['kategori']) ? trim($_GET['kategori']) : '';
$filtre_durum    = isset($_GET['durum']) ? trim($_GET['durum']) : '';
$arama           = isset($_GET['ara']) ? trim($_GET['ara']) : '';
$sirala          = isset($_GET['sirala']) ? trim($_GET['sirala']) : 'tarih_azalan';
if (!isset($siralamalar[$sirala])) {
    $sirala = 'tarih_azalan';
}

$filtre_aktif = ($filtre_kategori !== '' || $filtre_durum !== '' || $arama !== '' || $secili_ay !== 'tumu' || $sirala !== 'tarih_azalan');

$listelenen = kayitlari_filtrele($kullanici_id, $arama, $filtre_kategori, $filtre_durum, $secili_ay, $sirala);

/* ---------- Hesaplamalar ---------- */
$ozet           = istatistik_hesapla($donem_kayitlari);
$dagilim        = kategori_dagilimi($donem_kayitlari);
$yaklasanlar    = yaklasan_odemeler($donem_kayitlari, 4);
$harcanan       = $ozet['odenen_tutar'] + $ozet['odenecek_tutar'];
$limit          = limit_durumu($harcanan, $aktif_kullanici['aylik_limit']);
$maas_tablo     = maas_ozeti($aktif_kullanici['aylik_maas'], $ozet['odenen_tutar'], $ozet['odenecek_tutar']);
$kiyas          = ay_karsilastir($tum_kayitlar, $secili_ay === 'tumu' ? date('Y-m') : $secili_ay);
$kumbara        = kumbara_ozeti($aktif_kullanici, $maas_tablo['kalan']);
$harcamasiz     = harcamasiz_gun_sayisi($tum_kayitlar);
$spark_tutarlar = son_gunler_dagilimi($donem_kayitlari, 6);
$spark_odenen   = son_gunler_dagilimi(array_values(array_filter($donem_kayitlari, fn($r) => $r['durum'] === 'Ödendi')), 6);
$kategoriler    = array_unique(array_column($tum_kayitlar, 'kategori'));
sort($kategoriler);
$liste_toplami  = array_sum(array_column($listelenen, 'tutar'));

// Varsayılan aylık kumbara katkısı (kaydırıcı başlangıcı)
$varsayilan_aylik_birikim = max(500, min(15000, (int)(round(max(1000, $maas_tablo['kalan'] * 0.5) / 250) * 250)));

// Kavanoz kartları için en çok harcanan 4 kategori ve semboller
$kavanoz_renkler = ['#1d3e35', '#c46d46', '#7c9689', '#b8947e'];
$ilk_dort = array_slice($dagilim, 0, 4, true);

// CSV bağlantısı için mevcut filtreler
$indir_sorgu = http_build_query(array_filter([
    'ay'       => $secili_ay,
    'kategori' => $filtre_kategori,
    'durum'    => $filtre_durum,
    'ara'      => $arama,
    'sirala'   => $sirala,
]));

$sayfa_basligi = 'Panel';
$aktif_sayfa   = 'panel';
require 'parcalar/ust.php';
?>

<!-- SAYFA BAŞLIĞI -->
<header class="sayfa-basi">
    <div>
        <h1 class="sayfa-manset"><?= guvenli(selamlama()) ?>, <em><?= guvenli($aktif_kullanici['ilk_ad']) ?></em></h1>
        <p class="sayfa-alt-not">
            Bu görünümde <?= $ozet['toplam_kayit'] ?> kayıt listeleniyor · <?= $ozet['odenecek_adet'] ?> bekleyen ödeme mevcut.
        </p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
        <a href="profil.php" class="dugme dugme-cizgi">Maaş &amp; Profil</a>
        <a href="ekle.php" class="dugme dugme-ana">+ Yeni harcama</a>
    </div>
</header>

<!-- BİLDİRİMLER -->
<?php if (isset($_GET['hosgeldin'])): ?>
    <div class="bildirim bildirim-basari">Giriş başarılı. Bütçe verilerin MySQL'den yüklendi.</div>
<?php elseif (isset($_GET['yeni_hesap'])): ?>
    <div class="bildirim bildirim-basari">E-postan doğrulandı ve hesabın oluşturuldu! İlk harcamanı ekleyerek başlayabilirsin.</div>
<?php elseif (isset($_GET['eklendi'])): ?>
    <div class="bildirim bildirim-basari">Yeni kayıt veritabanına işlendi.</div>
<?php elseif (isset($_GET['duzenlendi']) || isset($_GET['guncellendi'])): ?>
    <div class="bildirim bildirim-basari">Kayıt bilgileri başarıyla güncellendi.</div>
<?php elseif (isset($_GET['silindi'])): ?>
    <div class="bildirim bildirim-basari">Kayıt veritabanından silindi.</div>
<?php elseif (isset($_GET['durum_degisti'])): ?>
    <div class="bildirim bildirim-basari">Kaydın durumu <strong><?= guvenli($_GET['durum_degisti']) ?></strong> olarak güncellendi.</div>
<?php elseif (isset($_GET['aktarildi'])): ?>
    <?php $aktarilan = (int)$_GET['aktarildi']; ?>
    <div class="bildirim <?= $aktarilan > 0 ? 'bildirim-basari' : 'bildirim-bilgi' ?>">
        <?= $aktarilan > 0
            ? $aktarilan . ' adet tekrarlayan sabit gider ' . guvenli(ay_etiketi($secili_ay)) . ' dönemine Ödenecek olarak aktarıldı.'
            : 'Tüm sabit giderlerin bu dönemde zaten mevcut; mükerrer kayıt eklenmedi.' ?>
    </div>
<?php elseif (isset($_GET['kumbara'])): ?>
    <div class="bildirim bildirim-basari">Kumbara ve birikim hedefi bilgilerin güncellendi.</div>
<?php elseif (isset($_GET['sifirlandi'])): ?>
    <div class="bildirim bildirim-bilgi">Defter örnek verilere sıfırlandı.</div>
<?php elseif (isset($_GET['hata']) && $_GET['hata'] === 'bulunamadi'): ?>
    <div class="bildirim bildirim-hata">Geçersiz veya bulunmayan bir kayıt numarası gönderildi ya da bu kayıt üzerinde işlem yapma yetkiniz yok.</div>
<?php elseif (isset($_GET['hata'])): ?>
    <div class="bildirim bildirim-hata">İstenen işlem tamamlanamadı. Lütfen tekrar deneyin.</div>
<?php endif; ?>

<!-- KOYU YEŞİL HERO KOKPİT: KUMBARA PROJEKSİYONU & KEMER DOLUM -->
<section class="hero-kokpit" aria-label="Kumbara ve birikim hedefi">
    <!-- Sol: Rakamlar & Aylık Katkı Kaydırıcısı -->
    <div>
        <span class="hero-ust-etiket">Birikim Kumbarası</span>
        <strong class="hero-dev"><?= para_formati($kumbara['biriken']) ?></strong>
        <span class="hero-alt-bilgi">Hedef: <?= para_formati($kumbara['hedef']) ?> · Kalan <?= para_formati($kumbara['kalan']) ?></span>

        <div class="hero-slider-kutu">
            <div class="slider-baslik">
                <span>Aylık ayıracağım tutar</span>
                <strong id="aylikDeger"><?= number_format($varsayilan_aylik_birikim, 0, ',', '.') ?> ₺</strong>
            </div>
            <input type="range" id="birikimSlider" class="hero-range"
                   min="250" max="20000" step="250" value="<?= $varsayilan_aylik_birikim ?>"
                   aria-label="Aylık birikim tutarı">
            <p class="slider-ipucu">Kaydırıcıyı oynatarak hedef tarihinin nasıl değiştiğini gör.</p>
        </div>
    </div>

    <!-- Orta: Canlı SVG Kesikli Projeksiyon Grafiği -->
    <div class="hero-grafik">
        <div class="hero-grafik-ust">
            <span class="hedef-tarih-metin">Tahmini hedef:<strong id="hedefAyYazi">—</strong></span>
            <span class="hedef-sure-etiket" id="hedefSureYazi">Hesaplanıyor…</span>
        </div>

        <svg class="projeksiyon-svg" viewBox="0 0 420 140" role="img" aria-label="Birikim projeksiyon çizgisi">
            <!-- Hedef üst çizgisi -->
            <line x1="12" y1="28" x2="408" y2="28" stroke="rgba(244,241,234,0.22)" stroke-width="1"/>
            <text x="12" y="21" fill="rgba(244,241,234,0.65)" font-family="IBM Plex Mono, monospace" font-size="10">
                <?= number_format($kumbara['hedef'], 0, ',', '.') ?> ₺
            </text>
            <!-- Taban çizgisi -->
            <line x1="12" y1="118" x2="408" y2="118" stroke="rgba(244,241,234,0.18)" stroke-width="1"/>
            <!-- Mevcut birikim alanı -->
            <path id="mevcutAlan" d="M12,118 L12,96 L90,82 L90,118 Z" fill="rgba(244,241,234,0.12)"/>
            <polyline id="mevcutCizgi" points="12,96 90,82" fill="none" stroke="#fdfcfa" stroke-width="2.5" stroke-linecap="round"/>
            <!-- Kesikli projeksiyon çizgisi -->
            <line id="projeksiyonCizgi" x1="90" y1="82" x2="290" y2="28" stroke="#f4f1ea" stroke-width="2" stroke-dasharray="5 5"/>
            <line id="projeksiyonDikey" x1="290" y1="28" x2="290" y2="118" stroke="rgba(244,241,234,0.28)" stroke-width="1" stroke-dasharray="3 4"/>
            <!-- Başlangıç ve hedef düğümleri -->
            <circle cx="90" cy="82" r="4.5" fill="#fdfcfa"/>
            <circle id="hedefNokta" cx="290" cy="28" r="10" fill="#e6a07d" stroke="#1d3e35" stroke-width="2"/>
            <text id="hedefIkon" x="290" y="32" text-anchor="middle" fill="#1d3e35" font-size="10" font-weight="700">✦</text>
            <!-- Yıl etiketleri -->
            <g fill="rgba(244,241,234,0.58)" font-family="IBM Plex Mono, monospace" font-size="10">
                <text x="12" y="135"><?= date('Y') ?></text>
                <text x="115" y="135"><?= date('Y') + 1 ?></text>
                <text x="220" y="135"><?= date('Y') + 2 ?></text>
                <text x="325" y="135"><?= date('Y') + 3 ?></text>
            </g>
        </svg>
    </div>

    <!-- Sağ: Kemer Biçimli Dolum Göstergesi & Hızlı Ekleme -->
    <div class="hero-kemer-alani">
        <div class="hero-kemer" title="Bakır: Mevcut birikim (%<?= $kumbara['yuzde'] ?>) · Kesikli: Ay sonu kalan maaş eklendiğinde (%<?= $kumbara['potansiyel_yuzde'] ?>)">
            <div class="hero-kemer-potansiyel" style="height: <?= $kumbara['potansiyel_yuzde'] ?>%"></div>
            <div class="hero-kemer-sivi" style="height: <?= $kumbara['yuzde'] ?>%"></div>
            <div class="hero-kemer-ikon" aria-hidden="true">✦</div>
            <div class="hero-kemer-etiket">
                <strong>%<?= (int)round($kumbara['yuzde']) ?></strong>
                <span title="<?= guvenli($kumbara['ad']) ?>"><?= guvenli($kumbara['ad']) ?></span>
            </div>
        </div>

        <div class="hero-kumbara-aksiyon">
            <form method="POST" action="index.php" style="display:inline-flex;gap:5px">
                <input type="hidden" name="islem" value="kumbara_guncelle">
                <input type="hidden" name="ay" value="<?= guvenli($secili_ay) ?>">
                <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                <button type="submit" name="hizli_ekle" value="500" class="hero-hap-btn">+500 ₺</button>
                <button type="submit" name="hizli_ekle" value="1000" class="hero-hap-btn">+1.000 ₺</button>
            </form>

            <details class="kumbara-duzenle-acilir">
                <summary class="hero-hap-btn" style="cursor:pointer">✎ Düzenle</summary>
                <form method="POST" action="index.php" class="kumbara-duzenle-form">
                    <input type="hidden" name="islem" value="kumbara_guncelle">
                    <input type="hidden" name="ay" value="<?= guvenli($secili_ay) ?>">
                    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">

                    <label class="alan">
                        <span class="alan-etiket">Hedef adı</span>
                        <input type="text" name="hedef_ad" class="girdi" maxlength="80" value="<?= guvenli($kumbara['ad']) ?>" required>
                    </label>
                    <div class="alan-ikili">
                        <label class="alan">
                            <span class="alan-etiket">Hedef tutar (₺)</span>
                            <input type="text" name="hedef_tutar" class="girdi" inputmode="decimal" value="<?= number_format($kumbara['hedef'], 2, ',', '.') ?>" required>
                        </label>
                        <label class="alan">
                            <span class="alan-etiket">Biriken (₺)</span>
                            <input type="text" name="hedef_biriken" class="girdi" inputmode="decimal" value="<?= number_format($kumbara['biriken'], 2, ',', '.') ?>" required>
                        </label>
                    </div>
                    <button type="submit" class="dugme dugme-ana dugme-genis">Kumbarayı güncelle</button>
                </form>
            </details>
        </div>
    </div>
</section>

<!-- 4'LÜ BİRLEŞİK KPI BANDI (Mini Sparkline'lı) + LİMİT ÇUBUĞU -->
<section class="kagit kpi-serit" aria-label="Bütçe özeti">
    <div class="kpi-hucre">
        <div class="kpi-metin">
            <span class="kpi-baslik">Aylık Maaş / Gelir</span>
            <strong class="kpi-deger"><?= para_formati($maas_tablo['maas']) ?></strong>
            <span class="kpi-alt">Kalan: <strong class="<?= $maas_tablo['kalan'] < 0 ? 'metin-kirmizi' : 'metin-yesil' ?>"><?= para_formati($maas_tablo['kalan']) ?></strong></span>
        </div>
        <div class="mini-sparkline yesil" aria-hidden="true">
            <?php foreach ([35, 52, 46, 68, 74, 92] as $h): ?><span style="height:<?= $h ?>%"></span><?php endforeach; ?>
        </div>
    </div>

    <div class="kpi-hucre">
        <div class="kpi-metin">
            <span class="kpi-baslik">Dönem Gideri</span>
            <strong class="kpi-deger"><?= para_formati($ozet['toplam_tutar']) ?></strong>
            <span class="kpi-alt"><?= $ozet['toplam_kayit'] ?> kayıt · <?= guvenli(ay_etiketi($secili_ay)) ?></span>
        </div>
        <div class="mini-sparkline bakir" aria-hidden="true">
            <?php foreach ($spark_tutarlar as $h): ?><span style="height:<?= $h ?>%"></span><?php endforeach; ?>
        </div>
    </div>

    <div class="kpi-hucre">
        <div class="kpi-metin">
            <span class="kpi-baslik">Ödenen Tutar</span>
            <strong class="kpi-deger"><?= para_formati($ozet['odenen_tutar']) ?></strong>
            <span class="kpi-alt"><?= $ozet['odenen_adet'] ?> kayıt · %<?= $ozet['odenen_yuzde'] ?> tamam</span>
        </div>
        <div class="mini-sparkline yesil" aria-hidden="true">
            <?php foreach ($spark_odenen as $h): ?><span style="height:<?= $h ?>%"></span><?php endforeach; ?>
        </div>
    </div>

    <div class="kpi-hucre">
        <div class="kpi-metin">
            <span class="kpi-baslik">Bekleyen / Seri</span>
            <strong class="kpi-deger"><?= para_formati($ozet['odenecek_tutar']) ?></strong>
            <span class="kpi-alt"><?= $ozet['odenecek_adet'] ?> bekleyen · <?= $harcamasiz ?> sakin gün</span>
        </div>
        <div class="mini-sparkline bakir" aria-hidden="true">
            <?php foreach ([28, 60, 42, 76, 54, 88] as $h): ?><span style="height:<?= $h ?>%"></span><?php endforeach; ?>
        </div>
    </div>

    <!-- İnce Aylık Limit Çubuğu -->
    <div class="limit-satir">
        <div class="limit-ust">
            <span>Aylık harcama limiti: <strong><?= para_formati($aktif_kullanici['aylik_limit']) ?></strong> · <?= guvenli($limit['mesaj']) ?></span>
            <span class="limit-yuzde <?= $limit['seviye'] ?>">%<?= $limit['yuzde'] ?> kullanıldı</span>
        </div>
        <div class="limit-cubuk">
            <div class="limit-dolgu <?= $limit['seviye'] ?>" style="width: <?= $limit['cubuk'] ?>%"></div>
        </div>
        <div class="limit-alt">
            <span><?= $kiyas['onceki_toplam'] > 0
                ? guvenli(ay_etiketi($kiyas['onceki_ay'])) . ' ayına göre ' . ($kiyas['fark_tutar'] > 0 ? '▲ %' . abs($kiyas['fark_yuzde']) . ' artış' : '▼ %' . abs($kiyas['fark_yuzde']) . ' tasarruf')
                : 'Dönem karşılaştırması için yeterli veri henüz yok.' ?></span>
            <span><?= $limit['kalan'] >= 0 ? 'Limitten kalan: ' . para_formati($limit['kalan']) : 'Limit aşımı: ' . para_formati(abs($limit['kalan'])) ?></span>
        </div>
    </div>
</section>

<!-- KEMERLİ 4 KATEGORİ KAVANOZU + YAKLAŞAN ÖDEMELER -->
<section class="ikili-izgara">
    <article class="kagit kart">
        <header class="kart-basi">
            <div>
                <h2 class="kart-baslik">Öne çıkan 4 kategori</h2>
                <span class="kucuk-not">Toplam harcamadaki paylarına göre</span>
            </div>
            <a href="rapor.php?ay=<?= urlencode($secili_ay) ?>" class="ince-baglanti">Tüm rapor &amp; takvim →</a>
        </header>

        <?php if (empty($ilk_dort)): ?>
            <p class="bos-metin">Bu dönemde henüz kategori verisi yok.</p>
        <?php else: ?>
            <div class="kavanoz-izgara">
                <?php $k_idx = 0; foreach ($ilk_dort as $kat => $bilgi):
                    $renk = $kavanoz_renkler[$k_idx % count($kavanoz_renkler)];
                    $yukseklik = max(14, min(92, (int)round($bilgi['yuzde'])));
                    $bas = mb_strtoupper(mb_substr($kat, 0, 1, 'UTF-8'), 'UTF-8');
                    $k_idx++;
                ?>
                    <a href="index.php?ay=<?= urlencode($secili_ay) ?>&amp;kategori=<?= urlencode($kat) ?>#defterKutu" class="kavanoz-kart">
                        <div class="kemer-kavanoz">
                            <div class="kemer-dolgu" style="height: <?= $yukseklik ?>%; --renk: <?= $renk ?>"></div>
                            <span class="kemer-ikon"><?= guvenli($bas) ?></span>
                        </div>
                        <span class="kavanoz-ad"><?= guvenli($kat) ?></span>
                        <strong class="kavanoz-tutar"><?= para_formati($bilgi['toplam']) ?></strong>
                        <span class="kavanoz-yuzde">%<?= $bilgi['yuzde'] ?> · <?= $bilgi['adet'] ?> kayıt</span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </article>

    <article class="kagit kart">
        <header class="kart-basi">
            <div>
                <h2 class="kart-baslik">Yaklaşan ödemeler</h2>
                <span class="kucuk-not"><?= $ozet['odenecek_adet'] ?> bekleyen işlem</span>
            </div>
        </header>

        <?php if (empty($yaklasanlar)): ?>
            <p class="bos-metin">Bekleyen ödemen yok. Harika gidiyorsun! ✓</p>
        <?php else: ?>
            <ol class="yaklasan-liste">
                <?php foreach ($yaklasanlar as $odeme):
                    if ($odeme['kalan_gun'] < 0) { $etiket = abs($odeme['kalan_gun']) . ' gün gecikti'; $sinif = 'gecikti'; }
                    elseif ($odeme['kalan_gun'] === 0) { $etiket = 'Bugün'; $sinif = 'bugun'; }
                    elseif ($odeme['kalan_gun'] <= 3) { $etiket = $odeme['kalan_gun'] . ' gün kaldı'; $sinif = 'yakin'; }
                    else { $etiket = $odeme['kalan_gun'] . ' gün kaldı'; $sinif = 'uzak'; }
                ?>
                    <li class="yaklasan-oge <?= $sinif ?>">
                        <span class="takvim-yapragi">
                            <b><?= date('d', strtotime($odeme['tarih'])) ?></b>
                            <small><?= kisa_ay($odeme['tarih']) ?></small>
                        </span>
                        <span class="yaklasan-bilgi">
                            <strong><?= guvenli($odeme['baslik']) ?></strong>
                            <small><?= guvenli($odeme['kategori']) ?> · <?= guvenli($etiket) ?></small>
                        </span>
                        <span class="yaklasan-sag">
                            <span class="tutar"><?= para_formati($odeme['tutar']) ?></span>
                            <form action="durum.php" method="POST">
                                <input type="hidden" name="id" value="<?= (int)$odeme['id'] ?>">
                                <input type="hidden" name="durum" value="Ödendi">
                                <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                                <button type="submit" class="hizli-odendi-btn">✓ Ödendi</button>
                            </form>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </article>
</section>

<!-- KAYIT DEFTERİ -->
<section class="kagit defter" id="defterKutu">
    <header class="defter-basi">
        <div class="defter-baslik-grup">
            <h2 class="kart-baslik">Kayıt defteri</h2>
            <span class="kucuk-not">
                <?= count($listelenen) ?> kayıt · Toplam <?= para_formati($liste_toplami) ?><?= $filtre_aktif ? ' (filtreli)' : '' ?>
            </span>
        </div>

        <div class="defter-kontroller">
            <form method="POST" action="index.php" style="display:inline">
                <input type="hidden" name="islem" value="tekrarlayan_aktar">
                <input type="hidden" name="hedef_ay" value="<?= guvenli($secili_ay === 'tumu' ? date('Y-m') : $secili_ay) ?>">
                <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                <button type="submit" class="dugme dugme-kucuk" title="Sabit giderleri bu aya kopyala">↻ Sabitleri aktar</button>
            </form>
            <a href="indir.php?<?= guvenli($indir_sorgu) ?>" class="dugme dugme-kucuk">⬇ CSV indir</a>
            <button type="button" class="dugme dugme-kucuk" id="sikisikDugme" onclick="defterSikistir()">↕ Sıkışık</button>
            <button type="button" class="dugme dugme-kucuk" id="kucultDugme" onclick="defterKucult()" aria-expanded="true">▾ Küçült</button>
        </div>
    </header>

    <div class="defter-govde" id="defterGovde">
        <!-- Dönem & Durum Hap Çipleri -->
        <div class="hap-satir">
            <div class="hap-filtreler" aria-label="Durum filtreleri">
                <?php
                $durum_sayilari = [
                    ''          => ['ad' => 'Tümü',      'sayi' => $ozet['toplam_kayit']],
                    'Ödendi'    => ['ad' => 'Ödendi',    'sayi' => $ozet['odenen_adet']],
                    'Ödenecek'  => ['ad' => 'Ödenecek',  'sayi' => $ozet['odenecek_adet']],
                    'Ertelendi' => ['ad' => 'Ertelendi', 'sayi' => $ozet['ertelenen_adet']],
                ];
                foreach ($durum_sayilari as $dk => $dv):
                    $qs = http_build_query(array_filter([
                        'ay' => $secili_ay, 'ara' => $arama, 'kategori' => $filtre_kategori, 'durum' => $dk, 'sirala' => $sirala,
                    ]));
                ?>
                    <a href="index.php?<?= guvenli($qs) ?>#defterKutu" class="hap-cip <?= $filtre_durum === $dk ? 'aktif' : '' ?>">
                        <?= guvenli($dv['ad']) ?> <span class="hap-sayac"><?= $dv['sayi'] ?></span>
                    </a>
                <?php endforeach; ?>
            </div>

            <div class="hap-filtreler" aria-label="Dönem seçici">
                <a href="index.php?ay=tumu" class="hap-cip <?= $secili_ay === 'tumu' ? 'aktif' : '' ?>">Tüm Dönemler</a>
                <?php foreach ($ay_listesi as $ym): ?>
                    <a href="index.php?ay=<?= urlencode($ym) ?>" class="hap-cip <?= $secili_ay === $ym ? 'aktif' : '' ?>">
                        <?= guvenli(ay_etiketi($ym)) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Arama + Kategori + Durum + Sıralama Formu (GET) -->
        <div class="defter-filtre-cubuk">
            <form method="GET" action="index.php" class="filtre-formu">
                <input type="hidden" name="ay" value="<?= guvenli($secili_ay) ?>">

                <input type="search" name="ara" class="girdi girdi-kucuk" style="flex:1;min-width:190px"
                       placeholder="Başlık veya açıklamada ara…" value="<?= guvenli($arama) ?>">

                <select name="kategori" class="girdi girdi-kucuk">
                    <option value="">Tüm kategoriler</option>
                    <?php foreach ($kategoriler as $kat): ?>
                        <option value="<?= guvenli($kat) ?>" <?= $filtre_kategori === $kat ? 'selected' : '' ?>><?= guvenli($kat) ?></option>
                    <?php endforeach; ?>
                </select>

                <select name="durum" class="girdi girdi-kucuk">
                    <option value="">Tüm durumlar</option>
                    <?php foreach (['Ödendi', 'Ödenecek', 'Ertelendi'] as $d): ?>
                        <option value="<?= $d ?>" <?= $filtre_durum === $d ? 'selected' : '' ?>><?= $d ?></option>
                    <?php endforeach; ?>
                </select>

                <select name="sirala" class="girdi girdi-kucuk" aria-label="Sıralama">
                    <?php foreach ($siralamalar as $kod => $secenek): ?>
                        <option value="<?= guvenli($kod) ?>" <?= $sirala === $kod ? 'selected' : '' ?>><?= guvenli($secenek['etiket']) ?></option>
                    <?php endforeach; ?>
                </select>

                <button type="submit" class="dugme dugme-ana">Uygula</button>
                <?php if ($filtre_kategori !== '' || $filtre_durum !== '' || $arama !== '' || $sirala !== 'tarih_azalan'): ?>
                    <a href="index.php?ay=<?= urlencode($secili_ay) ?>" class="dugme dugme-sade">Temizle</a>
                <?php endif; ?>
            </form>
        </div>

        <div class="tablo-kaydir">
            <table class="defter-tablo">
                <thead>
                    <tr>
                        <th class="sutun-tarih">Tarih / No</th>
                        <th>Kayıt</th>
                        <th>Kategori</th>
                        <th>Durum</th>
                        <th class="sag">Tutar</th>
                        <th class="sutun-islem">İşlem</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($listelenen)): ?>
                        <tr>
                            <td colspan="6">
                                <div class="bos-durum">
                                    <span class="bos-isaret">∅</span>
                                    <strong><?= ($arama !== '' || $filtre_kategori !== '' || $filtre_durum !== '') ? 'Arama ve filtre ölçütlerinize uygun kayıt bulunamadı.' : 'Bu dönemde kayıt bulunamadı.' ?></strong>
                                    <span><?= $filtre_aktif ? 'Arama kelimesini veya filtreleri değiştirmeyi deneyin.' : 'İlk kaydını ekleyerek başla.' ?></span>
                                    <div style="display:flex;gap:10px;margin-top:8px">
                                        <?php if ($filtre_kategori !== '' || $filtre_durum !== '' || $arama !== ''): ?>
                                            <a href="index.php?ay=<?= urlencode($secili_ay) ?>" class="dugme dugme-cizgi">Filtreleri temizle</a>
                                        <?php elseif ($secili_ay !== 'tumu'): ?>
                                            <a href="index.php?ay=tumu" class="dugme dugme-cizgi">Tüm dönemleri göster</a>
                                        <?php endif; ?>
                                        <a href="ekle.php" class="dugme dugme-ana">+ Yeni kayıt</a>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($listelenen as $kayit):
                            $durum = durum_bilgisi($kayit['durum']);
                            $zaman = strtotime($kayit['tarih']);
                            $kalan = gun_farki($kayit['tarih']);
                        ?>
                            <tr class="satir-<?= $durum['sinif'] ?>">
                                <td class="sutun-tarih">
                                    <span class="tarih-gun"><?= date('d.m', $zaman) ?></span>
                                    <span class="tarih-yil"><?= date('Y', $zaman) ?> · #<?= (int)$kayit['id'] ?></span>
                                </td>
                                <td>
                                    <div class="kayit-baslik-satir">
                                        <strong class="kayit-baslik"><?= guvenli($kayit['baslik']) ?></strong>
                                        <?php if (!empty($kayit['tekrarlayan'])): ?>
                                            <span class="sabit-etiket" title="Her ay tekrarlayan sabit gider">↻ Sabit</span>
                                        <?php endif; ?>
                                        <?php if (!empty($kayit['dekont'])): ?>
                                            <a href="<?= guvenli($kayit['dekont']) ?>" target="_blank" rel="noopener" class="dekont-etiket">📎 Fiş</a>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($kayit['aciklama'] !== ''): ?>
                                        <span class="kayit-aciklama"><?= guvenli($kayit['aciklama']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="kategori-mur" style="--renk: <?= kategori_rengi($kayit['kategori']) ?>">
                                        <?= guvenli($kayit['kategori']) ?>
                                    </span>
                                </td>
                                <td class="durum-hucre">
                                    <details class="durum-acilir">
                                        <summary class="durum-tetik" title="Durumu değiştirmek için tıkla">
                                            <?php if ($durum['sinif'] === 'odendi'): ?>
                                                <span class="muhur">✓ Ödendi ▾</span>
                                            <?php else: ?>
                                                <span class="durum-etiket <?= $durum['sinif'] ?>"><?= guvenli($durum['etiket']) ?> ▾</span>
                                            <?php endif; ?>
                                        </summary>
                                        <div class="durum-balon">
                                            <span class="durum-balon-baslik">Durumu değiştir</span>
                                            <form action="durum.php" method="POST" class="durum-balon-form">
                                                <input type="hidden" name="id" value="<?= (int)$kayit['id'] ?>">
                                                <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                                                <button type="submit" name="durum" value="Ödendi" class="durum-secim secim-odendi <?= $kayit['durum'] === 'Ödendi' ? 'aktif' : '' ?>">✓ Ödendi</button>
                                                <button type="submit" name="durum" value="Ödenecek" class="durum-secim secim-odenecek <?= $kayit['durum'] === 'Ödenecek' ? 'aktif' : '' ?>">⏳ Ödenecek</button>
                                                <button type="submit" name="durum" value="Ertelendi" class="durum-secim secim-ertelendi <?= $kayit['durum'] === 'Ertelendi' ? 'aktif' : '' ?>">⏸ Ertelendi</button>
                                            </form>
                                        </div>
                                    </details>
                                    <?php if ($durum['sinif'] === 'odenecek' && $kalan < 0): ?>
                                        <span class="durum-alt metin-kirmizi"><?= abs($kalan) ?> gün gecikti</span>
                                    <?php elseif ($durum['sinif'] === 'odenecek'): ?>
                                        <span class="durum-alt"><?= $kalan === 0 ? 'bugün son gün' : $kalan . ' gün kaldı' ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="sag"><span class="tutar"><?= para_formati($kayit['tutar']) ?></span></td>
                                <td class="sutun-islem">
                                    <div class="islem-grup">
                                        <a href="duzenle.php?id=<?= (int)$kayit['id'] ?>" class="duzenle-dugme" title="Düzenle" aria-label="Düzenle">✎</a>
                                        <form action="sil.php" method="POST" onsubmit="return confirm('“<?= guvenli($kayit['baslik']) ?>” silinsin mi?');">
                                            <input type="hidden" name="id" value="<?= (int)$kayit['id'] ?>">
                                            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                                            <button type="submit" class="sil-dugme" title="Sil" aria-label="Sil">×</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <?php if (!empty($listelenen)): ?>
                    <tfoot>
                        <tr>
                            <td colspan="4" class="sag">Listelenen toplam</td>
                            <td class="sag"><span class="tutar"><?= para_formati($liste_toplami) ?></span></td>
                            <td></td>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>

        <footer class="defter-alt">
            <form method="POST" action="index.php" onsubmit="return confirm('Tüm kayıtlar silinip örnek veriler yüklensin mi?');">
                <input type="hidden" name="islem" value="sifirla">
                <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                <button type="submit" class="dugme dugme-sade">↺ Örnek verilere sıfırla</button>
            </form>
        </footer>
    </div>
</section>

<script>
// 1) İnteraktif Kumbara Projeksiyon Kaydırıcısı
(function () {
    var slider  = document.getElementById('birikimSlider');
    var ayDeger = document.getElementById('aylikDeger');
    var tarihEl = document.getElementById('hedefAyYazi');
    var sureEl  = document.getElementById('hedefSureYazi');
    var cizgi   = document.getElementById('projeksiyonCizgi');
    var dikey   = document.getElementById('projeksiyonDikey');
    var nokta   = document.getElementById('hedefNokta');
    var ikon    = document.getElementById('hedefIkon');
    if (!slider) return;

    var kalanTutar = <?= json_encode((float)$kumbara['kalan']) ?>;
    var aylar = ['Ocak','Şubat','Mart','Nisan','Mayıs','Haziran','Temmuz','Ağustos','Eylül','Ekim','Kasım','Aralık'];

    function guncelle() {
        var aylik = parseInt(slider.value, 10) || 500;
        ayDeger.textContent = aylik.toLocaleString('tr-TR') + ' ₺';

        if (kalanTutar <= 0) {
            tarihEl.textContent = 'Tamamlandı!';
            sureEl.textContent  = 'Hedefe ulaşıldı';
            cizgi.setAttribute('x2', 120);
            dikey.setAttribute('x1', 120); dikey.setAttribute('x2', 120);
            nokta.setAttribute('cx', 120); ikon.setAttribute('x', 120);
            return;
        }

        var aySayisi = Math.ceil(kalanTutar / aylik);
        var hedefTarih = new Date();
        hedefTarih.setMonth(hedefTarih.getMonth() + aySayisi);
        tarihEl.textContent = aylar[hedefTarih.getMonth()] + ' ' + hedefTarih.getFullYear();

        var yil = Math.floor(aySayisi / 12);
        var ay  = aySayisi % 12;
        sureEl.textContent = (yil > 0 ? yil + ' yıl ' : '') + (ay > 0 ? ay + ' ay kaldı' : (yil > 0 ? '' : '1 ay'));

        // Grafikteki x konumu (1 ay..48 ay -> 125..400 arası)
        var x = Math.round(125 + Math.min(aySayisi, 48) / 48 * 270);
        cizgi.setAttribute('x2', x);
        dikey.setAttribute('x1', x); dikey.setAttribute('x2', x);
        nokta.setAttribute('cx', x); ikon.setAttribute('x', x);
    }

    slider.addEventListener('input', guncelle);
    guncelle();
})();

// 2) Defteri küçült / genişlet ve Sıkışık görünüm
var defterKutu   = document.getElementById('defterKutu');
var kucultDugme  = document.getElementById('kucultDugme');
var sikisikDugme = document.getElementById('sikisikDugme');

function defterDurumUygula() {
    var kapali  = localStorage.getItem('defter_kapali') === '1';
    var sikisik = localStorage.getItem('defter_sikisik') === '1';
    defterKutu.classList.toggle('kapali', kapali);
    defterKutu.classList.toggle('sikisik', sikisik);
    kucultDugme.textContent = kapali ? '▸ Genişlet' : '▾ Küçült';
    kucultDugme.setAttribute('aria-expanded', kapali ? 'false' : 'true');
    sikisikDugme.classList.toggle('aktif-dugme', sikisik);
}
function defterKucult() {
    localStorage.setItem('defter_kapali', localStorage.getItem('defter_kapali') === '1' ? '0' : '1');
    defterDurumUygula();
}
function defterSikistir() {
    localStorage.setItem('defter_sikisik', localStorage.getItem('defter_sikisik') === '1' ? '0' : '1');
    defterDurumUygula();
}
defterDurumUygula();

// 3) Açılır menüleri dışarı tıklanınca kapat
document.addEventListener('click', function (e) {
    document.querySelectorAll('details.durum-acilir[open], details.kumbara-duzenle-acilir[open]').forEach(function (acik) {
        if (!acik.contains(e.target)) acik.removeAttribute('open');
    });
});
</script>

<?php require 'parcalar/alt.php'; ?>
