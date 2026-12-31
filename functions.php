<?php
/**
 * BütçeTakip — Yardımcı Fonksiyonlar (functions.php)
 *
 * Projede tekrar eden işler burada fonksiyonlara ayrılmıştır:
 *   - Güvenlik:      guvenli(), csrf_token(), csrf_dogrula(), kullanici_dogrula()
 *   - Veritabanı:    kullanici_getir(), kullanici_olustur(), kullanici_adi_var_mi(),
 *                    kayitlari_getir(), kayit_ekle(), kayit_sil(), kayit_durum_guncelle()
 *   - Biçimlendirme: para_formati(), tarih_formati(), uzun_tarih(), selamlama()
 *   - Hesaplama:     istatistik_hesapla(), kategori_dagilimi(), yaklasan_odemeler(),
 *                    limit_durumu(), gun_farki()
 *   - Görünüm:       durum_bilgisi(), kategori_rengi()
 */

// Tarih/saat hesaplarının Türkiye saatine göre yapılması için
date_default_timezone_set('Europe/Istanbul');

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/veriler.php';

/* =====================================================================
   1) GÜVENLİK
   ===================================================================== */

/**
 * Kullanıcı girdisini HTML'e yazdırmadan önce güvenli hale getirir (XSS önleme).
 * <, >, ", ', & karakterleri HTML varlıklarına (&lt; &gt; ...) dönüştürülür.
 */
function guvenli($veri) {
    if ($veri === null) {
        return '';
    }
    return htmlspecialchars(trim((string)$veri), ENT_QUOTES, 'UTF-8');
}

/**
 * Kullanıcı adı ve şifreyi veritabanındaki kayıtla karşılaştırır.
 * Şifre, password_verify() ile saklanan hash'e karşı kontrol edilir.
 *
 * @return int|null Doğruysa kullanıcı ID'si, yanlışsa null
 */
function kullanici_dogrula($kullanici_adi, $sifre) {
    $sorgu = db()->prepare('SELECT id, sifre_hash FROM kullanicilar WHERE kullanici_adi = ?');
    $sorgu->execute([mb_strtolower(trim($kullanici_adi), 'UTF-8')]);
    $satir = $sorgu->fetch();

    if ($satir && password_verify($sifre, $satir['sifre_hash'])) {
        return (int)$satir['id'];
    }
    return null;
}

/**
 * Formlar için tek kullanımlık olmayan oturum anahtarı (CSRF token) üretir.
 * Başka bir siteden gizlice gönderilen sahte formları engellemek için kullanılır.
 */
function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Formdan gelen token ile oturumdaki token aynı mı kontrol eder.
 */
function csrf_dogrula($gelen_token) {
    return isset($_SESSION['csrf_token'])
        && is_string($gelen_token)
        && hash_equals($_SESSION['csrf_token'], $gelen_token);
}

/* =====================================================================
   2) VERİTABANI İŞLEMLERİ (PDO + hazırlanmış ifadeler)
   ===================================================================== */

/**
 * ID'ye göre kullanıcıyı getirir (şifre hash'i hariç).
 */
function kullanici_getir($id) {
    $sorgu = db()->prepare('SELECT id, kullanici_adi, ad_soyad, eposta, google_id, eposta_dogrulandi,
                                   aylik_maas, aylik_limit, hedef_ad, hedef_tutar, hedef_biriken, olusturma
                            FROM kullanicilar WHERE id = ?');
    $sorgu->execute([$id]);
    $kullanici = $sorgu->fetch();
    return $kullanici ?: null;
}

/**
 * Kullanıcı adı daha önce alınmış mı? ($haric_id: profil düzenlerken kendisini sayma)
 */
function kullanici_adi_var_mi($kullanici_adi, $haric_id = 0) {
    $sorgu = db()->prepare('SELECT COUNT(*) FROM kullanicilar WHERE kullanici_adi = ? AND id <> ?');
    $sorgu->execute([$kullanici_adi, $haric_id]);
    return (int)$sorgu->fetchColumn() > 0;
}

/**
 * Yeni kullanıcıyı veritabanına ekler, oluşan ID'yi döndürür.
 * Şifre password_hash() ile özetlenerek saklanır.
 */
function kullanici_olustur($kullanici_adi, $ad_soyad, $eposta, $sifre, $maas, $limit) {
    $sorgu = db()->prepare('INSERT INTO kullanicilar (kullanici_adi, ad_soyad, eposta, sifre_hash, aylik_maas, aylik_limit)
                            VALUES (?, ?, ?, ?, ?, ?)');
    $sorgu->execute([$kullanici_adi, $ad_soyad, $eposta ?: null, password_hash($sifre, PASSWORD_DEFAULT), $maas, $limit]);
    return (int)db()->lastInsertId();
}

/**
 * Kodda önceden belirlenmiş güvenli sıralama seçenekleri (beyaz liste).
 * Kullanıcıdan gelen 'sirala' parametresi doğrudan SQL'e yazılmaz, bu tablodan seçilir.
 */
function siralama_secenekleri() {
    return [
        'tarih_azalan' => ['etiket' => 'Tarih (Yeni → Eski)',    'sql' => 'tarih DESC, id DESC'],
        'tarih_artan'  => ['etiket' => 'Tarih (Eski → Yeni)',    'sql' => 'tarih ASC, id ASC'],
        'id_azalan'    => ['etiket' => 'Kayıt No (Azalan)',      'sql' => 'id DESC'],
        'id_artan'     => ['etiket' => 'Kayıt No (Artan)',       'sql' => 'id ASC'],
        'tutar_azalan' => ['etiket' => 'Tutar (Yüksek → Düşük)', 'sql' => 'tutar DESC, id DESC'],
        'tutar_artan'  => ['etiket' => 'Tutar (Düşük → Yüksek)', 'sql' => 'tutar ASC, id ASC'],
    ];
}

/**
 * Giriş yapan kullanıcının harcama kayıtlarını getirir.
 */
function kayitlari_getir($kullanici_id) {
    return kayitlari_filtrele($kullanici_id);
}

/**
 * Arama, kategori/durum/dönem filtresi ve sıralamayı MySQL PDO sorgusuyla uygular.
 * Kayıt sahipliği WHERE kullanici_id = ? koşuluyla sunucu tarafında zorunlu tutulur.
 */
function kayitlari_filtrele($kullanici_id, $arama = '', $kategori = '', $durum = '', $ay = 'tumu', $sirala = 'tarih_azalan') {
    $secenekler = siralama_secenekleri();
    if (!isset($secenekler[$sirala])) {
        $sirala = 'tarih_azalan';
    }
    $order_by = $secenekler[$sirala]['sql'];

    $kosullar     = ['kullanici_id = ?'];
    $parametreler = [(int)$kullanici_id];

    if ($ay !== '' && $ay !== 'tumu' && preg_match('/^\d{4}-\d{2}$/', $ay)) {
        $kosullar[]     = "DATE_FORMAT(tarih, '%Y-%m') = ?";
        $parametreler[] = $ay;
    }

    if ($kategori !== '') {
        $kosullar[]     = 'kategori = ?';
        $parametreler[] = $kategori;
    }

    if ($durum !== '') {
        $kosullar[]     = 'durum = ?';
        $parametreler[] = $durum;
    }

    if ($arama !== '') {
        $kosullar[]     = '(baslik LIKE ? OR aciklama LIKE ?)';
        $aranan         = '%' . $arama . '%';
        $parametreler[] = $aranan;
        $parametreler[] = $aranan;
    }

    $sql = 'SELECT id, baslik, kategori, tutar, aciklama, durum, tarih, odeme_tarihi, tekrarlayan, dekont
            FROM harcamalar
            WHERE ' . implode(' AND ', $kosullar) . '
            ORDER BY ' . $order_by;

    $sorgu = db()->prepare($sql);
    $sorgu->execute($parametreler);
    $kayitlar = $sorgu->fetchAll();

    foreach ($kayitlar as $i => $k) {
        $kayitlar[$i]['tutar']       = (float)$k['tutar'];
        $kayitlar[$i]['tekrarlayan'] = (int)$k['tekrarlayan'];
    }
    return $kayitlar;
}

/**
 * Düzenleme sayfası için tek bir harcama kaydını getirir (kullanıcı kontrolüyle).
 */
function kayit_getir($kullanici_id, $kayit_id) {
    $sorgu = db()->prepare('SELECT id, baslik, kategori, tutar, aciklama, durum, tarih, odeme_tarihi, tekrarlayan, dekont
                            FROM harcamalar WHERE id = ? AND kullanici_id = ?');
    $sorgu->execute([$kayit_id, $kullanici_id]);
    $kayit = $sorgu->fetch();
    if ($kayit) {
        $kayit['tutar']       = (float)$kayit['tutar'];
        $kayit['tekrarlayan'] = (int)$kayit['tekrarlayan'];
    }
    return $kayit ?: null;
}

/**
 * Yeni harcama kaydı ekler.
 */
function kayit_ekle($kullanici_id, $baslik, $kategori, $tutar, $aciklama, $durum, $tarih, $tekrarlayan = 0, $dekont = null) {
    $odeme = $durum === 'Ödendi' ? date('Y-m-d') : null;
    $sorgu = db()->prepare('INSERT INTO harcamalar (kullanici_id, baslik, kategori, tutar, aciklama, durum, tarih, odeme_tarihi, tekrarlayan, dekont)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $sorgu->execute([$kullanici_id, $baslik, $kategori, $tutar, $aciklama, $durum, $tarih, $odeme, (int)$tekrarlayan, $dekont]);
}

/**
 * Mevcut harcama kaydını günceller (duzenle.php).
 */
function kayit_guncelle($kullanici_id, $kayit_id, $baslik, $kategori, $tutar, $aciklama, $durum, $tarih, $tekrarlayan = 0, $dekont = null) {
    $odeme = $durum === 'Ödendi' ? date('Y-m-d') : null;
    $sorgu = db()->prepare('UPDATE harcamalar
                            SET baslik = ?, kategori = ?, tutar = ?, aciklama = ?, durum = ?,
                                tarih = ?, odeme_tarihi = ?, tekrarlayan = ?, dekont = ?
                            WHERE id = ? AND kullanici_id = ?');
    $sorgu->execute([$baslik, $kategori, $tutar, $aciklama, $durum, $tarih, $odeme, (int)$tekrarlayan, $dekont, $kayit_id, $kullanici_id]);
    return $sorgu->rowCount() > 0;
}

/**
 * Kaydı siler (varsa yüklü dekont dosyasını da diskten temizler).
 */
function kayit_sil($kullanici_id, $kayit_id) {
    $mevcut = kayit_getir($kullanici_id, $kayit_id);
    if ($mevcut && !empty($mevcut['dekont'])) {
        $dosya_yolu = __DIR__ . '/' . $mevcut['dekont'];
        if (is_file($dosya_yolu)) {
            @unlink($dosya_yolu);
        }
    }
    $sorgu = db()->prepare('DELETE FROM harcamalar WHERE id = ? AND kullanici_id = ?');
    $sorgu->execute([$kayit_id, $kullanici_id]);
    return $sorgu->rowCount() > 0;
}

/**
 * Kaydın durumunu değiştirir (Ödendi / Ödenecek / Ertelendi).
 */
function kayit_durum_guncelle($kullanici_id, $kayit_id, $yeni_durum) {
    $odeme = $yeni_durum === 'Ödendi' ? date('Y-m-d') : null;
    $sorgu = db()->prepare('UPDATE harcamalar SET durum = ?, odeme_tarihi = ? WHERE id = ? AND kullanici_id = ?');
    $sorgu->execute([$yeni_durum, $odeme, $kayit_id, $kullanici_id]);
    return $sorgu->rowCount() > 0;
}

/**
 * Fatura dekontu / fiş fotoğrafı yükleme ($_FILES).
 * Yalnızca JPG, PNG, WEBP, GIF ve PDF dosyalarını (en fazla 5 MB) kabul eder.
 */
function dekont_yukle($dosya, &$hata) {
    if (empty($dosya) || !isset($dosya['error']) || $dosya['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($dosya['error'] !== UPLOAD_ERR_OK) {
        $hata = 'Dekont dosyası yüklenirken bir hata oluştu.';
        return null;
    }

    if ($dosya['size'] > 5 * 1024 * 1024) {
        $hata = 'Dekont dosyası en fazla 5 MB olabilir.';
        return null;
    }

    $uzanti = strtolower(pathinfo($dosya['name'], PATHINFO_EXTENSION));
    $izinli = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf'];
    if (!in_array($uzanti, $izinli, true)) {
        $hata = 'Yalnızca JPG, PNG, WEBP, GIF veya PDF formatında fiş/dekont yükleyebilirsiniz.';
        return null;
    }

    $klasor = __DIR__ . '/yuklemeler';
    if (!is_dir($klasor)) {
        mkdir($klasor, 0775, true);
    }

    $yeni_ad = 'dekont_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $uzanti;
    $hedef   = $klasor . '/' . $yeni_ad;

    if (!move_uploaded_file($dosya['tmp_name'], $hedef)) {
        $hata = 'Dekont dosyası sunucuya kaydedilemedi.';
        return null;
    }

    return 'yuklemeler/' . $yeni_ad;
}

/**
 * Kullanıcının tekrarlayan (sabit) giderlerini hedef aya ('YYYY-MM') kopyalar.
 * Aynı başlık o ayda zaten varsa mükerrer eklemez. Eklenen kayıt sayısını döndürür.
 */
function tekrarlayan_giderleri_aktar($kullanici_id, $hedef_ay = null) {
    if (!$hedef_ay || !preg_match('/^\d{4}-\d{2}$/', $hedef_ay)) {
        $hedef_ay = date('Y-m');
    }

    $pdo = db();
    // Kullanıcının tekrarlayan olarak işaretlenmiş benzersiz gider şablonlarını al
    $sorgu = $pdo->prepare('SELECT baslik, kategori, tutar, aciklama, tarih
                            FROM harcamalar
                            WHERE kullanici_id = ? AND tekrarlayan = 1
                            ORDER BY tarih DESC, id DESC');
    $sorgu->execute([$kullanici_id]);
    $sablonlar = $sorgu->fetchAll();

    // Hedef ayda mevcut olan başlıkları bul
    $mevcut_sorgu = $pdo->prepare("SELECT LOWER(baslik) FROM harcamalar WHERE kullanici_id = ? AND DATE_FORMAT(tarih, '%Y-%m') = ?");
    $mevcut_sorgu->execute([$kullanici_id, $hedef_ay]);
    $mevcut_basliklar = $mevcut_sorgu->fetchAll(PDO::FETCH_COLUMN);

    $gorulen = [];
    $eklenen = 0;

    foreach ($sablonlar as $s) {
        // Başlığın başındaki "Geçen Ay " ifadesini temizle
        $temiz_baslik = preg_replace('/^Geçen Ay\s+/iu', '', $s['baslik']);
        $anahtar      = mb_strtolower($temiz_baslik, 'UTF-8');

        if (isset($gorulen[$anahtar]) || in_array($anahtar, $mevcut_basliklar, true)) {
            continue;
        }
        $gorulen[$anahtar] = true;

        // Orijinal kaydın gününü koru (ayın son gününü aşmasın)
        $gun = (int)date('d', strtotime($s['tarih']));
        $ayin_son_gunu = (int)date('t', strtotime($hedef_ay . '-01'));
        $yeni_gun = str_pad((string)min($gun, $ayin_son_gunu), 2, '0', STR_PAD_LEFT);
        $yeni_tarih = $hedef_ay . '-' . $yeni_gun;

        kayit_ekle($kullanici_id, $temiz_baslik, $s['kategori'], (float)$s['tutar'], $s['aciklama'], 'Ödenecek', $yeni_tarih, 1, null);
        $eklenen++;
    }

    return $eklenen;
}

/**
 * Kullanıcının kumbara / birikim hedefini günceller.
 */
function kumbara_guncelle($kullanici_id, $hedef_ad, $hedef_tutar, $hedef_biriken) {
    $sorgu = db()->prepare('UPDATE kullanicilar SET hedef_ad = ?, hedef_tutar = ?, hedef_biriken = ? WHERE id = ?');
    $sorgu->execute([$hedef_ad, max(0, (float)$hedef_tutar), max(0, (float)$hedef_biriken), $kullanici_id]);
}

/* =====================================================================
   3) BİÇİMLENDİRME
   ===================================================================== */

/**
 * 14500.5 → "14.500,50 ₺"
 */
function para_formati($tutar) {
    return number_format((float)$tutar, 2, ',', '.') . ' ₺';
}

/**
 * "2026-11-06" → "6 Kasım 2026"
 */
function tarih_formati($tarih) {
    $zaman = strtotime((string)$tarih);
    if (!$zaman) {
        return '-';
    }
    $aylar = [1 => 'Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran',
              'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];

    return date('j', $zaman) . ' ' . $aylar[(int)date('n', $zaman)] . ' ' . date('Y', $zaman);
}

/**
 * "2026-11-06" → "Kas" (takvim yaprağı için kısa ay adı)
 */
function kisa_ay($tarih) {
    $kisa = [1 => 'Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'];
    return $kisa[(int)date('n', strtotime($tarih))];
}

/**
 * Bugünün tarihini gün adıyla döndürür: "6 Kasım 2026, Cuma"
 */
function uzun_tarih() {
    $gunler = ['Pazar', 'Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi'];
    return tarih_formati(date('Y-m-d')) . ', ' . $gunler[(int)date('w')];
}

/**
 * Saate göre selamlama metni döndürür (koşul yapısı örneği).
 */
function selamlama() {
    $saat = (int)date('H');

    if ($saat >= 5 && $saat < 12) {
        return 'Günaydın';
    } elseif ($saat >= 12 && $saat < 18) {
        return 'İyi günler';
    } elseif ($saat >= 18 && $saat < 22) {
        return 'İyi akşamlar';
    } else {
        return 'İyi geceler';
    }
}

/* =====================================================================
   4) HESAPLAMA
   ===================================================================== */

/**
 * Toplam kayıt, toplam tutar, ödenen / bekleyen tutar ve adetleri hesaplar.
 */
function istatistik_hesapla($kayitlar) {
    $ozet = [
        'toplam_kayit'   => count($kayitlar),
        'toplam_tutar'   => 0.0,
        'odenen_tutar'   => 0.0,
        'odenecek_tutar' => 0.0,
        'ertelenen_tutar'=> 0.0,
        'odenen_adet'    => 0,
        'odenecek_adet'  => 0,
        'ertelenen_adet' => 0,
        'odenen_yuzde'   => 0
    ];

    foreach ($kayitlar as $kayit) {
        $tutar = (float)$kayit['tutar'];
        $ozet['toplam_tutar'] += $tutar;

        if ($kayit['durum'] === 'Ödendi') {
            $ozet['odenen_tutar'] += $tutar;
            $ozet['odenen_adet']++;
        } elseif ($kayit['durum'] === 'Ödenecek') {
            $ozet['odenecek_tutar'] += $tutar;
            $ozet['odenecek_adet']++;
        } else {
            $ozet['ertelenen_tutar'] += $tutar;
            $ozet['ertelenen_adet']++;
        }
    }

    if ($ozet['toplam_tutar'] > 0) {
        $ozet['odenen_yuzde'] = round($ozet['odenen_tutar'] / $ozet['toplam_tutar'] * 100);
    }

    return $ozet;
}

/**
 * Kayıtları kategoriye göre gruplar: toplam tutar, adet ve yüzde.
 * Sonuç, en çok harcanan kategoriden en aza doğru sıralanır.
 * Halka grafik ve rapor sayfası bu fonksiyonu kullanır.
 */
function kategori_dagilimi($kayitlar) {
    $dagilim = [];
    $genel_toplam = 0;

    foreach ($kayitlar as $kayit) {
        $kat = $kayit['kategori'];
        if (!isset($dagilim[$kat])) {
            $dagilim[$kat] = ['toplam' => 0, 'adet' => 0, 'yuzde' => 0];
        }
        $dagilim[$kat]['toplam'] += (float)$kayit['tutar'];
        $dagilim[$kat]['adet']++;
        $genel_toplam += (float)$kayit['tutar'];
    }

    foreach ($dagilim as $kat => $bilgi) {
        $dagilim[$kat]['yuzde'] = $genel_toplam > 0 ? round($bilgi['toplam'] / $genel_toplam * 100, 1) : 0;
    }

    // Büyükten küçüğe sırala (anahtarları koruyarak)
    uasort($dagilim, function ($a, $b) {
        return $b['toplam'] <=> $a['toplam'];
    });

    return $dagilim;
}

/**
 * Bugün ile verilen tarih arasındaki gün farkı.
 * Pozitif: ileride, 0: bugün, negatif: geçmiş (gecikmiş).
 */
function gun_farki($tarih) {
    $bugun = strtotime(date('Y-m-d'));
    $hedef = strtotime($tarih);
    return (int)round(($hedef - $bugun) / 86400);
}

/**
 * Durumu "Ödenecek" olan kayıtları tarihe göre sıralar ve en yakın $adet tanesini döndürür.
 * Her kayda 'kalan_gun' alanı eklenir.
 */
function yaklasan_odemeler($kayitlar, $adet = 4) {
    $bekleyenler = [];

    foreach ($kayitlar as $kayit) {
        if ($kayit['durum'] === 'Ödenecek') {
            $kayit['kalan_gun'] = gun_farki($kayit['tarih']);
            $bekleyenler[] = $kayit;
        }
    }

    usort($bekleyenler, function ($a, $b) {
        return strcmp($a['tarih'], $b['tarih']);
    });

    return array_slice($bekleyenler, 0, $adet);
}

/**
 * Harcanan tutarın aylık limite oranını ve seviyesini döndürür.
 * Seviye: 'rahat' (< %60), 'dikkat' (%60–85), 'kritik' (> %85)
 */
function limit_durumu($harcanan, $limit) {
    $yuzde = $limit > 0 ? round($harcanan / $limit * 100) : 0;

    if ($yuzde < 60) {
        $seviye = 'rahat';
        $mesaj  = 'Bütçen rahat görünüyor.';
    } elseif ($yuzde <= 85) {
        $seviye = 'dikkat';
        $mesaj  = 'Limite yaklaşıyorsun, harcamalara dikkat.';
    } else {
        $seviye = 'kritik';
        $mesaj  = $yuzde > 100 ? 'Aylık limit aşıldı!' : 'Limitin neredeyse doldu.';
    }

    return [
        'yuzde'  => $yuzde,
        'cubuk'  => min($yuzde, 100), // Çubuk taşmasın diye en fazla %100
        'seviye' => $seviye,
        'mesaj'  => $mesaj,
        'kalan'  => $limit - $harcanan
    ];
}

/* =====================================================================
   5) GÖRÜNÜM YARDIMCILARI
   ===================================================================== */

/**
 * Duruma göre CSS sınıfı ve etiket döndürür.
 */
function durum_bilgisi($durum) {
    if ($durum === 'Ödendi') {
        return ['sinif' => 'odendi', 'etiket' => 'Ödendi'];
    } elseif ($durum === 'Ödenecek') {
        return ['sinif' => 'odenecek', 'etiket' => 'Ödenecek'];
    } elseif ($durum === 'Ertelendi') {
        return ['sinif' => 'ertelendi', 'etiket' => 'Ertelendi'];
    }
    return ['sinif' => 'belirsiz', 'etiket' => $durum];
}

/**
 * Her kategoriye sabit bir "mürekkep" rengi atar.
 * Listede olmayan (kullanıcının yazdığı) kategoriler için isimden türetilen bir renk seçilir.
 */
function kategori_rengi($kategori) {
    $renkler = [
        'Kira & Barınma' => '#1d3e35',
        'Gıda & Market'  => '#c46d46',
        'Faturalar'      => '#6c877a',
        'Abonelikler'    => '#b88b68',
        'Ulaşım'         => '#355c52',
        'Finans'         => '#9d4c36',
        'Eğitim & Kitap' => '#5b6c5d',
        'Sağlık'         => '#a86c6c',
        'Eğlence & Hobi' => '#7a8a58',
    ];

    if (isset($renkler[$kategori])) {
        return $renkler[$kategori];
    }

    $yedek = ['#1d3e35', '#c46d46', '#6c877a', '#b88b68', '#5b6c5d', '#9d4c36'];
    return $yedek[abs(crc32($kategori)) % count($yedek)];
}

/**
 * Maaşa göre ay sonu tablosu:
 *   - odenen:     maaştan çoktan çıkan para
 *   - bekleyen:   ödenecek faturalar
 *   - kalan:      maaş − ödenen − bekleyen (ay sonunda cepte kalacak tahmini tutar)
 *   - yüzdeler:   çubuk grafiği için
 */
function maas_ozeti($maas, $odenen, $bekleyen) {
    $maas  = (float)$maas;
    $kalan = $maas - $odenen - $bekleyen;

    $yuzde = function ($deger) use ($maas) {
        return $maas > 0 ? max(0, min(100, round($deger / $maas * 100, 1))) : 0;
    };

    return [
        'maas'           => $maas,
        'kalan'          => $kalan,
        'odenen_yuzde'   => $yuzde($odenen),
        'bekleyen_yuzde' => $yuzde($bekleyen),
        'kalan_yuzde'    => $yuzde(max(0, $kalan)),
        'tasarruf_orani' => $maas > 0 ? round($kalan / $maas * 100) : 0,
    ];
}

/**
 * Kullanıcının yazdığı tutarı sayıya çevrilebilir metne dönüştürür.
 *   "42.000,50" → "42000.50"   (Türkçe yazım)
 *   "1250,5"    → "1250.5"
 *   "1250.5"    → "1250.5"     (noktalı ondalık da kabul)
 */
function tutar_coz($metin) {
    $metin = str_replace([' ', '₺'], '', trim((string)$metin));
    if (strpos($metin, ',') !== false) {
        $metin = str_replace('.', '', $metin);   // binlik ayırıcı noktaları at
        $metin = str_replace(',', '.', $metin);  // ondalık virgülü noktaya çevir
    }
    return $metin;
}

/**
 * Kullanıcının profil ve maaş/limit bilgilerini veritabanında günceller.
 */
function kullanici_profil_guncelle($id, $kullanici_adi, $ad_soyad, $eposta, $maas, $limit) {
    $sorgu = db()->prepare('UPDATE kullanicilar
                            SET kullanici_adi = ?, ad_soyad = ?, eposta = ?, aylik_maas = ?, aylik_limit = ?
                            WHERE id = ?');
    $sorgu->execute([$kullanici_adi, $ad_soyad, $eposta ?: null, $maas, $limit, $id]);
}

/**
 * Kullanıcının mevcut şifresini doğrulayıp yeni şifre hash'ini kaydeder.
 */
function kullanici_sifre_degistir($id, $mevcut_sifre, $yeni_sifre) {
    $sorgu = db()->prepare('SELECT sifre_hash FROM kullanicilar WHERE id = ?');
    $sorgu->execute([$id]);
    $hash = $sorgu->fetchColumn();

    if (!$hash || !password_verify($mevcut_sifre, $hash)) {
        return false;
    }

    $guncelle = db()->prepare('UPDATE kullanicilar SET sifre_hash = ? WHERE id = ?');
    $guncelle->execute([password_hash($yeni_sifre, PASSWORD_DEFAULT), $id]);
    return true;
}

/**
 * "2026-11" → "Kasım 2026" (dönem seçici için Türkçe ay-yıl etiketi)
 */
function ay_etiketi($yil_ay) {
    if (!preg_match('/^(\d{4})-(\d{2})$/', (string)$yil_ay, $m)) {
        return 'Tüm Dönemler';
    }
    $aylar = [1 => 'Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran',
              'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
    $ay_no = (int)$m[2];
    return ($aylar[$ay_no] ?? $m[2]) . ' ' . $m[1];
}

/**
 * Kayıtlarda geçen tüm ayları ('YYYY-MM') yeniden eskiye döndürür (içinde bulunduğumuz ay dahil).
 */
function mevcut_aylar($kayitlar) {
    $aylar = [date('Y-m') => true];
    foreach ($kayitlar as $k) {
        $ym = substr((string)$k['tarih'], 0, 7);
        if (preg_match('/^\d{4}-\d{2}$/', $ym)) {
            $aylar[$ym] = true;
        }
    }
    $liste = array_keys($aylar);
    rsort($liste);
    return $liste;
}

/**
 * Seçilen ayın toplam giderini bir önceki ayla karşılaştırır.
 */
function ay_karsilastir($tum_kayitlar, $secili_ay) {
    if (!$secili_ay || !preg_match('/^\d{4}-\d{2}$/', $secili_ay)) {
        $secili_ay = date('Y-m');
    }
    $onceki_ay = date('Y-m', strtotime($secili_ay . '-01 -1 month'));

    $bu_toplam     = 0.0;
    $onceki_toplam = 0.0;

    foreach ($tum_kayitlar as $k) {
        $ym = substr((string)$k['tarih'], 0, 7);
        if ($ym === $secili_ay) {
            $bu_toplam += (float)$k['tutar'];
        } elseif ($ym === $onceki_ay) {
            $onceki_toplam += (float)$k['tutar'];
        }
    }

    $fark_tutar = $bu_toplam - $onceki_toplam;
    $fark_yuzde = $onceki_toplam > 0 ? round(($fark_tutar / $onceki_toplam) * 100, 1) : null;

    return [
        'secili_ay'     => $secili_ay,
        'onceki_ay'     => $onceki_ay,
        'bu_toplam'     => $bu_toplam,
        'onceki_toplam' => $onceki_toplam,
        'fark_tutar'    => $fark_tutar,
        'fark_yuzde'    => $fark_yuzde,
    ];
}

/**
 * Kumbara / birikim hedefinin tamamlanma yüzdesini ve kalan tutarını hesaplar.
 */
function kumbara_ozeti($kullanici, $ay_sonu_kalan_maas = 0) {
    $hedef   = max(1, (float)($kullanici['hedef_tutar'] ?? 30000));
    $biriken = max(0, (float)($kullanici['hedef_biriken'] ?? 0));
    $yuzde   = min(100, round(($biriken / $hedef) * 100, 1));
    $kalan   = max(0, $hedef - $biriken);

    $potansiyel = $biriken + max(0, (float)$ay_sonu_kalan_maas);
    $potansiyel_yuzde = min(100, round(($potansiyel / $hedef) * 100, 1));

    return [
        'ad'               => $kullanici['hedef_ad'] ?? 'Birikim Hedefi',
        'hedef'            => $hedef,
        'biriken'          => $biriken,
        'kalan'            => $kalan,
        'yuzde'            => $yuzde,
        'potansiyel'       => $potansiyel,
        'potansiyel_yuzde' => $potansiyel_yuzde,
    ];
}

/* =====================================================================
   6) E-POSTA DOĞRULAMA (OTP), GOOGLE OAUTH VE YENİ PANEL YARDIMCILARI
   ===================================================================== */

/**
 * E-posta adresi daha önce kayıtlı mı kontrol eder ($haric_id: kendi hesabını hariç tut).
 */
function eposta_var_mi($eposta, $haric_id = 0) {
    $eposta = mb_strtolower(trim((string)$eposta), 'UTF-8');
    if ($eposta === '') {
        return false;
    }
    $sorgu = db()->prepare('SELECT COUNT(*) FROM kullanicilar WHERE LOWER(eposta) = ? AND id <> ?');
    $sorgu->execute([$eposta, (int)$haric_id]);
    return (int)$sorgu->fetchColumn() > 0;
}

/**
 * Google OAuth callback için varsayılan geri dönüş adresini üretir.
 */
function google_varsayilan_redirect_uri() {
    $sema = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dizin = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
    return $sema . '://' . $host . ($dizin !== '' ? $dizin : '') . '/google_callback.php';
}

/**
 * Google kimliği veya e-posta adresiyle mevcut kullanıcıyı bulur.
 * E-posta eşleşirse google_id alanını bağlar ve kullanıcı ID'sini döndürür.
 */
function google_kullanici_bul($google_id, $eposta) {
    $pdo = db();

    $sorgu = $pdo->prepare('SELECT id FROM kullanicilar WHERE google_id = ? LIMIT 1');
    $sorgu->execute([$google_id]);
    $id = $sorgu->fetchColumn();
    if ($id) {
        return (int)$id;
    }

    $eposta = mb_strtolower(trim((string)$eposta), 'UTF-8');
    if ($eposta !== '') {
        $sorgu = $pdo->prepare('SELECT id FROM kullanicilar WHERE LOWER(eposta) = ? LIMIT 1');
        $sorgu->execute([$eposta]);
        $id = $sorgu->fetchColumn();
        if ($id) {
            $pdo->prepare('UPDATE kullanicilar SET google_id = ?, eposta_dogrulandi = 1 WHERE id = ?')
                ->execute([$google_id, (int)$id]);
            return (int)$id;
        }
    }

    return null;
}

/**
 * Verilen isimden Türkçe karaktersiz, benzersiz bir kullanıcı adı üretir.
 */
function benzersiz_kullanici_adi_uret($temel_ad) {
    $harita = [
        'ç' => 'c', 'ğ' => 'g', 'ı' => 'i', 'ö' => 'o', 'ş' => 's', 'ü' => 'u',
        'Ç' => 'c', 'Ğ' => 'g', 'İ' => 'i', 'Ö' => 'o', 'Ş' => 's', 'Ü' => 'u',
    ];
    $temiz = strtr(mb_strtolower(trim((string)$temel_ad), 'UTF-8'), $harita);
    $temiz = preg_replace('/[^a-z0-9_]+/', '_', $temiz);
    $temiz = trim($temiz, '_');
    if (strlen($temiz) < 3) {
        $temiz = 'kullanici';
    }
    $temiz = substr($temiz, 0, 24);

    $aday = $temiz;
    $sayac = 1;
    while (kullanici_adi_var_mi($aday)) {
        $aday = substr($temiz, 0, 24) . '_' . $sayac;
        $sayac++;
    }
    return $aday;
}

/**
 * 6 haneli tek kullanımlık doğrulama kodu (OTP) üretir ve `eposta_dogrulamalar`
 * tablosuna şifrelenmiş (password_hash) hâlde 10 dakikalık süreyle kaydeder.
 */
function dogrulama_olustur($eposta, $kayit_tipi, $aday_veri) {
    $pdo    = db();
    $eposta = mb_strtolower(trim((string)$eposta), 'UTF-8');

    // Süresi geçmiş kayıtları ve aynı e-postaya ait eski bekleyen kodları temizle
    $pdo->exec('DELETE FROM eposta_dogrulamalar WHERE son_gecerlilik < NOW()');
    $pdo->prepare('DELETE FROM eposta_dogrulamalar WHERE LOWER(eposta) = ?')->execute([$eposta]);

    $kod   = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $token = bin2hex(random_bytes(32));
    $hash  = password_hash($kod, PASSWORD_DEFAULT);
    $simdi = date('Y-m-d H:i:s');
    $son   = date('Y-m-d H:i:s', time() + 600); // 10 dakika

    $sorgu = $pdo->prepare('INSERT INTO eposta_dogrulamalar
                            (token, eposta, kod_hash, kayit_tipi, aday_veri_json, deneme_sayisi, son_gonderim, son_gecerlilik)
                            VALUES (?, ?, ?, ?, ?, 0, ?, ?)');
    $sorgu->execute([
        $token,
        $eposta,
        $hash,
        $kayit_tipi === 'google' ? 'google' : 'normal',
        json_encode($aday_veri, JSON_UNESCAPED_UNICODE),
        $simdi,
        $son,
    ]);

    return ['token' => $token, 'kod' => $kod, 'son_gecerlilik' => $son];
}

/**
 * Token'a göre bekleyen e-posta doğrulama kaydını döndürür.
 */
function dogrulama_getir($token) {
    if (!is_string($token) || strlen($token) < 32) {
        return null;
    }
    $sorgu = db()->prepare('SELECT * FROM eposta_dogrulamalar WHERE token = ? LIMIT 1');
    $sorgu->execute([$token]);
    $satir = $sorgu->fetch();
    return $satir ?: null;
}

/**
 * 60 saniye bekleme (rate-limit) kontrolüyle yeni doğrulama kodu üretip günceller.
 */
function dogrulama_yeniden_gonder($token) {
    $kayit = dogrulama_getir($token);
    if (!$kayit) {
        return ['ok' => false, 'bekle' => 0, 'hata' => 'Doğrulama oturumu bulunamadı. Lütfen tekrar kayıt olun.'];
    }

    $gecen = time() - strtotime($kayit['son_gonderim']);
    if ($gecen < 60) {
        return ['ok' => false, 'bekle' => 60 - $gecen, 'hata' => 'Yeni kod istemek için ' . (60 - $gecen) . ' saniye bekleyin.'];
    }

    $yeni_kod = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $hash     = password_hash($yeni_kod, PASSWORD_DEFAULT);
    $simdi    = date('Y-m-d H:i:s');
    $son      = date('Y-m-d H:i:s', time() + 600);

    db()->prepare('UPDATE eposta_dogrulamalar
                   SET kod_hash = ?, deneme_sayisi = 0, son_gonderim = ?, son_gecerlilik = ?
                   WHERE id = ?')
        ->execute([$hash, $simdi, $son, (int)$kayit['id']]);

    $aday = json_decode($kayit['aday_veri_json'], true) ?: [];
    return [
        'ok'       => true,
        'kod'      => $yeni_kod,
        'eposta'   => $kayit['eposta'],
        'ad_soyad' => $aday['ad_soyad'] ?? 'Kullanıcı',
    ];
}

/**
 * Kullanıcının girdiği 6 haneli kodu doğrular; doğruysa `kullanicilar` tablosuna
 * kalıcı hesabı oluşturur ve geçici doğrulama kaydını siler.
 */
function dogrulama_onayla($token, $girilen_kod) {
    $pdo   = db();
    $kayit = dogrulama_getir($token);
    if (!$kayit) {
        return ['ok' => false, 'hata' => 'Doğrulama oturumu bulunamadı veya süresi doldu. Lütfen tekrar kayıt olun.'];
    }

    if (strtotime($kayit['son_gecerlilik']) < time()) {
        $pdo->prepare('DELETE FROM eposta_dogrulamalar WHERE id = ?')->execute([(int)$kayit['id']]);
        return ['ok' => false, 'hata' => 'Doğrulama kodunun süresi doldu. Lütfen yeniden kayıt olun.'];
    }

    if ((int)$kayit['deneme_sayisi'] >= 5) {
        $pdo->prepare('DELETE FROM eposta_dogrulamalar WHERE id = ?')->execute([(int)$kayit['id']]);
        return ['ok' => false, 'hata' => 'Çok fazla hatalı deneme yapıldı. Güvenlik nedeniyle kod iptal edildi.'];
    }

    $kod = preg_replace('/\D/', '', (string)$girilen_kod);
    if (strlen($kod) !== 6) {
        return ['ok' => false, 'hata' => 'Lütfen 6 haneli doğrulama kodunun tamamını girin.'];
    }

    if (!password_verify($kod, $kayit['kod_hash'])) {
        $yeni_deneme = (int)$kayit['deneme_sayisi'] + 1;
        $pdo->prepare('UPDATE eposta_dogrulamalar SET deneme_sayisi = ? WHERE id = ?')
            ->execute([$yeni_deneme, (int)$kayit['id']]);
        $kalan = max(0, 5 - $yeni_deneme);
        if ($kalan === 0) {
            $pdo->prepare('DELETE FROM eposta_dogrulamalar WHERE id = ?')->execute([(int)$kayit['id']]);
            return ['ok' => false, 'hata' => '5 kez hatalı kod girildi. Güvenlik nedeniyle kayıt iptal edildi.'];
        }
        return ['ok' => false, 'hata' => 'Doğrulama kodu hatalı. Kalan deneme hakkı: ' . $kalan];
    }

    $aday = json_decode($kayit['aday_veri_json'], true);
    if (!is_array($aday)) {
        return ['ok' => false, 'hata' => 'Kayıt bilgileri okunamadı. Lütfen yeniden kayıt olun.'];
    }

    $eposta = mb_strtolower(trim($kayit['eposta']), 'UTF-8');
    if (eposta_var_mi($eposta)) {
        $pdo->prepare('DELETE FROM eposta_dogrulamalar WHERE id = ?')->execute([(int)$kayit['id']]);
        return ['ok' => false, 'hata' => 'Bu e-posta adresi zaten başka bir hesapta kullanılıyor. Giriş yapabilirsiniz.'];
    }

    $kadi = $aday['kullanici_adi'] ?? benzersiz_kullanici_adi_uret(explode('@', $eposta)[0]);
    if (kullanici_adi_var_mi($kadi)) {
        $kadi = benzersiz_kullanici_adi_uret($kadi);
    }

    $sifre_hash = $aday['sifre_hash'] ?? password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
    $google_id  = $aday['google_id'] ?? null;
    $ad_soyad   = $aday['ad_soyad'] ?? $kadi;
    $maas       = (float)($aday['aylik_maas'] ?? 0);
    $limit      = (float)($aday['aylik_limit'] ?? 0);

    $ekle = $pdo->prepare('INSERT INTO kullanicilar
                           (kullanici_adi, ad_soyad, eposta, google_id, eposta_dogrulandi, sifre_hash, aylik_maas, aylik_limit)
                           VALUES (?, ?, ?, ?, 1, ?, ?, ?)');
    $ekle->execute([$kadi, $ad_soyad, $eposta, $google_id ?: null, $sifre_hash, $maas, $limit]);
    $yeni_id = (int)$pdo->lastInsertId();

    $pdo->prepare('DELETE FROM eposta_dogrulamalar WHERE id = ?')->execute([(int)$kayit['id']]);

    return ['ok' => true, 'kullanici_id' => $yeni_id];
}

/**
 * En son harcama tarihinden bugüne (veya ay içindeki) ardışık harcamasız gün sayısını döndürür.
 */
function harcamasiz_gun_sayisi($kayitlar) {
    $bugun = date('Y-m-d');
    $gunler = [];
    foreach ($kayitlar as $k) {
        if (!empty($k['tarih']) && $k['tarih'] <= $bugun) {
            $gunler[$k['tarih']] = true;
        }
    }
    $seri = 0;
    for ($i = 0; $i < 60; $i++) {
        $tarih = date('Y-m-d', strtotime('-' . $i . ' days'));
        if (isset($gunler[$tarih])) {
            break;
        }
        $seri++;
    }
    return min($seri, 30);
}

/**
 * Mini sparkline sütun grafikleri için son $adet kaydın normalize yüzdelerini döndürür.
 */
function son_gunler_dagilimi($kayitlar, $adet = 7) {
    $tutarlar = array_map(function ($k) {
        return (float)$k['tutar'];
    }, array_slice($kayitlar, 0, $adet));
    $tutarlar = array_reverse($tutarlar);

    while (count($tutarlar) < $adet) {
        array_unshift($tutarlar, 0.0);
    }

    $maks = max(1, max($tutarlar));
    $sonuc = [];
    foreach ($tutarlar as $t) {
        $sonuc[] = $t > 0 ? max(18, (int)round(($t / $maks) * 100)) : 14;
    }
    return $sonuc;
}

/**
 * rapor.php için seçili ayın (YYYY-MM) takvim ısı haritası verisini döndürür.
 */
function aylik_takvim_verisi($kayitlar, $yil_ay) {
    if (!preg_match('/^\d{4}-\d{2}$/', (string)$yil_ay)) {
        $yil_ay = date('Y-m');
    }

    $baslangic = strtotime($yil_ay . '-01');
    $gun_sayisi = (int)date('t', $baslangic);
    // Pazartesi = 1 .. Pazar = 7
    $ilk_bosluk = (int)date('N', $baslangic) - 1;

    $gunluk = [];
    foreach ($kayitlar as $k) {
        if (substr((string)$k['tarih'], 0, 7) === $yil_ay) {
            $gun = (int)date('j', strtotime($k['tarih']));
            $gunluk[$gun] = ($gunluk[$gun] ?? 0.0) + (float)$k['tutar'];
        }
    }

    $harcamasiz = 0;
    $gunler = [];
    for ($g = 1; $g <= $gun_sayisi; $g++) {
        $t = $gunluk[$g] ?? 0.0;
        if ($t == 0) {
            $harcamasiz++;
        }
        $tarih_str = $yil_ay . '-' . str_pad((string)$g, 2, '0', STR_PAD_LEFT);
        $gunler[] = [
            'gun'    => $g,
            'tarih'  => $tarih_str,
            'tutar'  => $t,
            'bugun'  => ($tarih_str === date('Y-m-d')),
        ];
    }

    return [
        'yil_ay'       => $yil_ay,
        'ilk_bosluk'   => $ilk_bosluk,
        'gunler'       => $gunler,
        'harcamasiz'   => $harcamasiz,
        'harcamali'    => $gun_sayisi - $harcamasiz,
    ];
}
