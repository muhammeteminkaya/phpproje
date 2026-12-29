<?php
/**
 * BütçeTakip — Kayıt Silme (sil.php)
 *
 * Yalnızca POST isteğini kabul eder (GET ile adres çubuğundan silme yapılamaz).
 * CSRF anahtarı ve kayıt sahipliği sunucu tarafında doğrulanır;
 * kayıt yoksa veya başka kullanıcıya aitse anlaşılır hata mesajıyla panele döner.
 */

require_once 'auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['id'])) {
    header('Location: index.php?hata=bulunamadi');
    exit;
}

if (!csrf_dogrula($_POST['csrf'] ?? '')) {
    header('Location: index.php?hata=oturum');
    exit;
}

$kayit_id = filter_var($_POST['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$kayit_id || !kayit_sil($kullanici_id, (int)$kayit_id)) {
    header('Location: index.php?hata=bulunamadi');
    exit;
}

header('Location: index.php?silindi=1');
exit;
