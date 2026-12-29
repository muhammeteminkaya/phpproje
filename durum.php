<?php
/**
 * BütçeTakip — Fatura / Harcama Durumu Güncelleme (durum.php)
 *
 * Tablodaki veya yaklaşan ödemelerdeki durum etiketine tıklandığında açılan
 * mini menüden (Ödendi / Ödenecek / Ertelendi) gelen POST isteğini işler.
 * Kayıt sahipliğini sunucu tarafında (kullanici_id ile) doğrular.
 */

require_once 'auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php?hata=bulunamadi');
    exit;
}

if (!csrf_dogrula($_POST['csrf'] ?? '')) {
    header('Location: index.php?hata=oturum');
    exit;
}

$kayit_id   = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$yeni_durum = isset($_POST['durum']) ? trim($_POST['durum']) : '';
$gecerli    = ['Ödendi', 'Ödenecek', 'Ertelendi'];

if (!$kayit_id || !in_array($yeni_durum, $gecerli, true)) {
    header('Location: index.php?hata=bulunamadi');
    exit;
}

// Kullanıcı mevcut durumuyla aynı durumu gönderirse yetkisiz sayma; önce sahipliği kontrol et
$mevcut = kayit_getir($kullanici_id, (int)$kayit_id);
if (!$mevcut) {
    header('Location: index.php?hata=bulunamadi');
    exit;
}

kayit_durum_guncelle($kullanici_id, (int)$kayit_id, $yeni_durum);

header('Location: index.php?durum_degisti=' . urlencode($yeni_durum));
exit;
