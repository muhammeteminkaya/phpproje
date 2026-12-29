<?php
/**
 * BütçeTakip — Excel / CSV Dışa Aktarma (indir.php)
 *
 * Kullanıcının harcama kayıtlarını (varsa aktif ay, kategori, durum ve arama filtrelerine göre)
 * Türkçe karakter uyumlu (UTF-8 BOM) ve noktalı virgül (;) ayrımlı CSV dosyası olarak indirir.
 * Microsoft Excel, LibreOffice ve Google E-Tablolar ile doğrudan açılır.
 */

require_once 'auth.php';

$secili_ay       = isset($_GET['ay']) ? trim($_GET['ay']) : 'tumu';
$filtre_kategori = isset($_GET['kategori']) ? trim($_GET['kategori']) : '';
$filtre_durum    = isset($_GET['durum']) ? trim($_GET['durum']) : '';
$arama           = isset($_GET['ara']) ? trim($_GET['ara']) : '';
$sirala          = isset($_GET['sirala']) ? trim($_GET['sirala']) : 'tarih_azalan';

$aktarilacak = kayitlari_filtrele($kullanici_id, $arama, $filtre_kategori, $filtre_durum, $secili_ay, $sirala);
$toplam      = array_sum(array_column($aktarilacak, 'tutar'));

$dosya_adi = 'butcetakip_' . $kullanici_adi . '_' . ($secili_ay ?: 'tum_donemler') . '_' . date('Ymd') . '.csv';

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $dosya_adi . '"');
header('Pragma: no-cache');
header('Expires: 0');

$cikti = fopen('php://output', 'w');

// Excel'in Türkçe karakterleri (ğ, ü, ş, ı, ö, ç, ₺) doğru tanıması için UTF-8 BOM
fwrite($cikti, "\xEF\xBB\xBF");

// Başlık satırı
fputcsv($cikti, ['ID', 'Tarih', 'Harcama Başlığı', 'Kategori', 'Durum', 'Sabit Gider', 'Tutar (TL)', 'Açıklama', 'Dekont'], ';');

foreach ($aktarilacak as $k) {
    fputcsv($cikti, [
        $k['id'],
        $k['tarih'],
        $k['baslik'],
        $k['kategori'],
        $k['durum'],
        !empty($k['tekrarlayan']) ? 'Evet' : 'Hayır',
        number_format((float)$k['tutar'], 2, ',', '.'),
        $k['aciklama'],
        !empty($k['dekont']) ? 'Var (' . basename($k['dekont']) . ')' : 'Yok',
    ], ';');
}

// Alt toplam satırı
fputcsv($cikti, ['', '', 'TOPLAM (' . count($aktarilacak) . ' kayıt)', '', '', '', number_format($toplam, 2, ',', '.'), '', ''], ';');

fclose($cikti);
exit;
