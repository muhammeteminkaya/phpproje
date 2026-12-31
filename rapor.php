<?php
/**
 * BütçeTakip — Kategori, Dönem Raporu ve Aylık Harcama Takvimi (rapor.php)
 */

require_once 'auth.php';

$tum_kayitlar = kayitlari_getir($kullanici_id);
$ay_listesi   = mevcut_aylar($tum_kayitlar);

$secili_ay = isset($_GET['ay']) ? trim($_GET['ay']) : 'tumu';
if ($secili_ay !== 'tumu' && !preg_match('/^\d{4}-\d{2}$/', $secili_ay)) {
    $secili_ay = 'tumu';
}

$kayitlar = kayitlari_filtrele($kullanici_id, '', '', '', $secili_ay, 'tarih_azalan');
$ozet     = istatistik_hesapla($kayitlar);
$dagilim  = kategori_dagilimi($kayitlar);
$kiyas    = ay_karsilastir($tum_kayitlar, $secili_ay === 'tumu' ? date('Y-m') : $secili_ay);
$takvim   = aylik_takvim_verisi($tum_kayitlar, $secili_ay === 'tumu' ? date('Y-m') : $secili_ay);
$seri     = harcamasiz_gun_sayisi($tum_kayitlar);

$en_buyuk = null;
foreach ($kayitlar as $kayit) {
    if ($en_buyuk === null || $kayit['tutar'] > $en_buyuk['tutar']) {
        $en_buyuk = $kayit;
    }
}

$ortalama     = $ozet['toplam_kayit'] > 0 ? $ozet['toplam_tutar'] / $ozet['toplam_kayit'] : 0;
$ilk_kategori = array_key_first($dagilim);
$en_yuksek    = $ilk_kategori !== null ? $dagilim[$ilk_kategori]['toplam'] : 0;

$durum_parcalari = [];
if ($ozet['toplam_tutar'] > 0) {
    $durum_parcalari = [
        'odendi'    => ['ad' => 'Ödendi',    'tutar' => $ozet['odenen_tutar']],
        'odenecek'  => ['ad' => 'Ödenecek',  'tutar' => $ozet['odenecek_tutar']],
        'ertelendi' => ['ad' => 'Ertelendi', 'tutar' => $ozet['ertelenen_tutar']],
    ];
    foreach ($durum_parcalari as $anahtar => $parca) {
        $durum_parcalari[$anahtar]['yuzde'] = round($parca['tutar'] / $ozet['toplam_tutar'] * 100, 1);
    }
}

$sayfa_basligi = 'Rapor & Takvim';
$aktif_sayfa   = 'rapor';
require 'parcalar/ust.php';
?>

<header class="sayfa-basi">
    <div>
        <h1 class="sayfa-manset">Rapor &amp; <em>harcama takvimi</em></h1>
        <p class="sayfa-alt-not">Dönem: <?= guvenli(ay_etiketi($secili_ay)) ?> · <?= $ozet['toplam_kayit'] ?> işlem inceleniyor.</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
        <a href="indir.php?ay=<?= urlencode($secili_ay) ?>" class="dugme dugme-cizgi">⬇ CSV indir</a>
        <button type="button" class="dugme dugme-ana" onclick="window.print()">Yazdır</button>
    </div>
</header>

<!-- HAP DÖNEM SEÇİCİ -->
<section class="kagit" style="padding:14px 20px;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
    <div class="hap-filtreler">
        <a href="rapor.php?ay=tumu" class="hap-cip <?= $secili_ay === 'tumu' ? 'aktif' : '' ?>">
            Tüm Dönemler <span class="hap-sayac"><?= count($tum_kayitlar) ?></span>
        </a>
        <?php foreach ($ay_listesi as $ym): ?>
            <a href="rapor.php?ay=<?= urlencode($ym) ?>" class="hap-cip <?= $secili_ay === $ym ? 'aktif' : '' ?>">
                <?= guvenli(ay_etiketi($ym)) ?>
            </a>
        <?php endforeach; ?>
    </div>

    <?php if ($kiyas['onceki_toplam'] > 0): ?>
        <?php $artis = $kiyas['fark_tutar'] > 0; ?>
        <span class="kiyas-rozet <?= $artis ? 'artis' : 'azalis' ?>">
            <?= guvenli(ay_etiketi($kiyas['secili_ay'])) ?> vs <?= guvenli(ay_etiketi($kiyas['onceki_ay'])) ?>:
            <strong><?= $artis ? '▲ %' . abs($kiyas['fark_yuzde']) . ' artış' : '▼ %' . abs($kiyas['fark_yuzde']) . ' tasarruf' ?></strong>
        </span>
    <?php endif; ?>
</section>

<!-- AYLIK HARCAMA TAKVİMİ (EAVORA Trackers esintili) -->
<section class="kagit kart">
    <header class="kart-basi">
        <div>
            <h2 class="kart-baslik">Aylık harcama takvimi</h2>
            <span class="kucuk-not"><?= guvenli(ay_etiketi($takvim['yil_ay'])) ?> — harcama yapılan ve sakin geçen günler</span>
        </div>
        <span class="ince-etiket"><?= $takvim['harcamali'] ?> harcamalı · <?= $takvim['harcamasiz'] ?> sakin gün</span>
    </header>

    <div class="takvim-kart-izgara">
        <div>
            <div class="takvim-basliklar">
                <span>Pzt</span><span>Sal</span><span>Çar</span><span>Per</span><span>Cum</span><span>Cmt</span><span>Paz</span>
            </div>
            <div class="takvim-gunler">
                <?php for ($b = 0; $b < $takvim['ilk_bosluk']; $b++): ?>
                    <div class="takvim-hucre bos"></div>
                <?php endfor; ?>

                <?php foreach ($takvim['gunler'] as $g):
                    $sinif = $g['tutar'] > 0 ? 'harcamali' : 'sakin';
                    if ($g['bugun']) $sinif .= ' bugun';
                ?>
                    <div class="takvim-hucre <?= $sinif ?>" title="<?= guvenli($g['tarih']) ?>: <?= para_formati($g['tutar']) ?>">
                        <strong><?= $g['gun'] ?></strong>
                        <small><?= $g['tutar'] > 0 ? number_format($g['tutar'], 0, ',', '.') . '₺' : 'Sakin' ?></small>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="takvim-lejant">
                <span><i style="background:var(--yesil-koyu)"></i>Harcamasız (sakin) gün</span>
                <span><i style="background:var(--bakir-soft);border:1px solid var(--bakir)"></i>Harcama yapılan gün</span>
            </div>
        </div>

        <aside class="takvim-seri-kutu">
            <div>
                <span class="hero-ust-etiket">Ardışık Sakin Gün</span>
                <div class="takvim-seri-sayi"><?= $seri ?></div>
                <p style="font-size:13px;color:rgba(244,241,234,.78);margin-top:6px">
                    <?= $seri === 0 ? 'Bugün bir harcama kaydı işlendi.' : 'Son harcamadan bu yana ' . $seri . ' gündür bütçeni koruyorsun.' ?>
                </p>
            </div>
            <div style="border-top:1px solid rgba(244,241,234,.18);padding-top:12px;font-family:var(--mono);font-size:11.5px;color:rgba(244,241,234,.82)">
                Bu ay sakin gün: <strong><?= $takvim['harcamasiz'] ?></strong><br>
                Bu ay işlem günü: <strong><?= $takvim['harcamali'] ?></strong>
            </div>
        </aside>
    </div>
</section>

<?php if (empty($kayitlar)): ?>
    <section class="kagit kart">
        <div class="bos-durum">
            <span class="bos-isaret">∅</span>
            <strong>Bu dönemde raporlanacak kayıt yok.</strong>
            <div style="display:flex;gap:10px;margin-top:8px">
                <?php if ($secili_ay !== 'tumu'): ?>
                    <a href="rapor.php?ay=tumu" class="dugme dugme-cizgi">Tüm dönemleri göster</a>
                <?php endif; ?>
                <a href="ekle.php" class="dugme dugme-ana">+ Yeni kayıt</a>
            </div>
        </div>
    </section>
<?php else: ?>

<!-- ÖNE ÇIKANLAR -->
<section class="uclu-izgara">
    <article class="kagit kart one-cikan">
        <span class="ust-etiket">En büyük kalem</span>
        <strong class="orta-rakam"><?= para_formati($en_buyuk['tutar']) ?></strong>
        <span class="kucuk-not"><?= guvenli($en_buyuk['baslik']) ?> · <?= tarih_formati($en_buyuk['tarih']) ?></span>
    </article>
    <article class="kagit kart one-cikan">
        <span class="ust-etiket">Kayıt başına ortalama</span>
        <strong class="orta-rakam"><?= para_formati($ortalama) ?></strong>
        <span class="kucuk-not"><?= $ozet['toplam_kayit'] ?> kayıt üzerinden</span>
    </article>
    <article class="kagit kart one-cikan">
        <span class="ust-etiket">En çok harcanan</span>
        <strong class="orta-rakam" style="color: <?= kategori_rengi($ilk_kategori) ?>"><?= guvenli($ilk_kategori) ?></strong>
        <span class="kucuk-not">Toplamın %<?= $dagilim[$ilk_kategori]['yuzde'] ?>’i</span>
    </article>
</section>

<!-- ÖDEME DURUMU -->
<section class="kagit kart">
    <header class="kart-basi">
        <h2 class="kart-baslik">Ödeme durumu dağılımı</h2>
        <span class="ince-etiket">Toplam <?= para_formati($ozet['toplam_tutar']) ?></span>
    </header>
    <div class="yigin-cubuk">
        <?php foreach ($durum_parcalari as $anahtar => $parca): ?>
            <?php if ($parca['yuzde'] > 0): ?>
                <span class="yigin-parca <?= $anahtar ?>" style="width: <?= $parca['yuzde'] ?>%" title="<?= $parca['ad'] ?>: %<?= $parca['yuzde'] ?>"></span>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
    <ul class="yigin-lejant">
        <?php foreach ($durum_parcalari as $anahtar => $parca): ?>
            <li><i class="nokta <?= $anahtar ?>"></i><?= $parca['ad'] ?> <b>%<?= $parca['yuzde'] ?></b> <span><?= para_formati($parca['tutar']) ?></span></li>
        <?php endforeach; ?>
    </ul>
</section>

<!-- KATEGORİ TABLOSU -->
<section class="kagit defter">
    <header class="defter-basi">
        <h2 class="kart-baslik">Kategorilere göre dağılım</h2>
        <span class="kucuk-not"><?= count($dagilim) ?> kategori · <?= guvenli(ay_etiketi($secili_ay)) ?></span>
    </header>
    <div class="tablo-kaydir">
        <table class="defter-tablo">
            <thead>
                <tr>
                    <th>Kategori</th>
                    <th class="sag">Adet</th>
                    <th class="cubuk-sutun">Pay</th>
                    <th class="sag">Toplam</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($dagilim as $kat => $bilgi): ?>
                    <tr>
                        <td><span class="kategori-mur" style="--renk: <?= kategori_rengi($kat) ?>"><?= guvenli($kat) ?></span></td>
                        <td class="sag tutar"><?= $bilgi['adet'] ?></td>
                        <td class="cubuk-sutun">
                            <span class="yatay-cubuk">
                                <span style="width: <?= $en_yuksek > 0 ? round($bilgi['toplam'] / $en_yuksek * 100) : 0 ?>%; background: <?= kategori_rengi($kat) ?>"></span>
                            </span>
                            <small>%<?= $bilgi['yuzde'] ?></small>
                        </td>
                        <td class="sag"><span class="tutar"><?= para_formati($bilgi['toplam']) ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td>Genel toplam</td>
                    <td class="sag tutar"><?= $ozet['toplam_kayit'] ?></td>
                    <td></td>
                    <td class="sag"><span class="tutar"><?= para_formati($ozet['toplam_tutar']) ?></span></td>
                </tr>
            </tfoot>
        </table>
    </div>
</section>

<?php endif; ?>

<?php require 'parcalar/alt.php'; ?>
