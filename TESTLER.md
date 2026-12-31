# BütçeTakip — Test Senaryoları ve Sonuçları (TESTLER.md)

Bu belge, **Vize Sonrası Beş Haftalık Proje Görevi** kapsamında zorunlu tutulan veritabanı, temel kayıt işlemleri (CRUD), arama-filtreleme-sıralama ve iki hesap arası kayıt sahipliği erişim testlerinin adımlarını ve doğrulanan sonuçlarını içerir.

---

## Test Ortamı ve Test Hesapları
* **Sunucu:** XAMPP (Apache + MySQL/MariaDB 10.4, PHP 8.2, PDO)
* **Veritabanı:** `kurulum.sql` ile sıfırdan kurulmuş `butcetakip`
* **Hesap 1:** `emin` / `1234` (`kullanici_id = 1`, `id = 1..8` kayıtları)
* **Hesap 2:** `misafir` / `misafir` (`kullanici_id = 2`, `id = 9..12` kayıtları)

---

## Test 1 — Temiz Veritabanı Kurulumu (`kurulum.sql`) ve SQL Kontrolü
* **Adımlar:**
  1. phpMyAdmin (veya MySQL CLI) üzerinden `butcetakip` veritabanı sıfırlanır ve `kurulum.sql` içe aktarılır.
  2. `SELECT id, kullanici_adi FROM kullanicilar;` ve `SELECT id, kullanici_id, baslik FROM harcamalar;` sorguları çalıştırılır.
  3. `SELECT * FROM harcamalar WHERE id = 1;` ile tek kayıt sorgulanır.
* **Beklenen ve Alınan Sonuç:** `kullanicilar` tablosunda 2 hesap (`emin`, `misafir`), `harcamalar` tablosunda 12 örnek kayıt hatasız oluşur; `id = 1` sorgusunda `Ev Kirası` kaydı gelir. **Başarılı.**

---

## Test 2 — Kayıt Ekleme, Doğrulama ve `htmlspecialchars()` Güvenliği
* **Adımlar:**
  1. `emin` hesabıyla giriş yapılarak `ekle.php` açılır.
  2. Başlık veya tutar boş bırakılarak form gönderilir.
  3. Ardından geçerli bir kayıt (`Başlık: <script>alert(1)</script> Kitap`, `Tutar: 250`, `Kategori: Eğitim & Kitap`, `Durum: Ödendi`, `Tarih: 2026-12-03`) gönderilir ve sayfa yenilenir.
* **Beklenen ve Alınan Sonuç:**
  * Zorunlu alanlar boşken veritabanına kayıt eklenmez ve alan altında Türkçe hata mesajı gösterilir.
  * Geçerli kayıt MySQL'e eklenir, sayfa yenilendiğinde listede kalır ve `<script>` etiketi çalıştırılmadan düz metin olarak güvenli biçimde gösterilir. **Başarılı.**

---

## Test 3 — Kayıt Güncelleme (`duzenle.php`) ve Geçersiz ID Kontrolü
* **Adımlar:**
  1. Kayıt defterinde bir satırın **✎** simgesine tıklanarak `duzenle.php?id=...` açılır. Mevcut bilgilerin formda dolu geldiği görülür.
  2. Başlık ve tutar değiştirilip kaydedilir; ana panele dönülüp sayfa yenilenir.
  3. Adres çubuğuna `duzenle.php?id=99999` veya `duzenle.php?id=abc` yazılır.
* **Beklenen ve Alınan Sonuç:**
  * Güncellenen kayıt veritabanında değişir ve sayfa yenilendiğinde yeni değerleriyle listelenir.
  * Olmayan veya geçersiz `id` için HTTP `404` koduyla *"Geçersiz veya bulunmayan bir kayıt numarası gönderildi ya da bu kayda erişim yetkiniz bulunmuyor."* mesajı gösterilir. **Başarılı.**

---

## Test 4 — Kayıt Silme (`sil.php`, POST + CSRF)
* **Adımlar:**
  1. Tarayıcı adres çubuğundan doğrudan `sil.php?id=2` (GET) açılmaya çalışılır.
  2. Ardından ana paneldeki bir kaydın `×` silme düğmesine tıklanıp onay verilir (`POST`).
* **Beklenen ve Alınan Sonuç:**
  * GET isteği kayıt silmeden panele yönlendirir.
  * POST isteğiyle gönderilen silme işleminde kayıt veritabanından silinir ve sayfayı yenileyince tekrar gelmez. **Başarılı.**

---

## Test 5 — Arama, Filtreleme ve Sıralamanın Birlikte Kullanılması
* **Adımlar:**
  1. `emin` hesabında arama kutusuna `Fatura` yazılır, durum filtresinden `Ödenecek` seçilir ve `Uygula` düğmesine basılır.
  2. Sıralama kutusu `Kayıt No (Artan)` (`id_artan`) ve ardından `Tarih (Eski → Yeni)` (`tarih_artan`) ve `Tarih (Yeni → Eski)` (`tarih_azalan`) olarak değiştirilir.
  3. Arama kutusuna veritabanında hiç bulunmayan `olmayan_kelime_xyz` yazılıp gönderilir.
* **Beklenen ve Alınan Sonuç:**
  * Arama (`Fatura`) + filtre (`Ödenecek`) birlikte çalışır (`Elektrik Faturası` ve `Doğalgaz Faturası` gelir).
  * Sıralama hem artan hem azalan yönde doğru sıralar; uygulanan arama, filtre ve sıralama değerleri form alanlarında korunur.
  * Sonuç bulunmayan aramada *"Arama ve filtre ölçütlerinize uygun kayıt bulunamadı."* mesajı görüntülenir. **Başarılı.**

---

## Test 6 — Oturum Zorunluluğu ve Çıkış Testi
* **Adımlar:**
  1. Tarayıcı çerezleri temizken (oturum açılmamışken) `index.php`, `ekle.php`, `duzenle.php?id=1`, `rapor.php` adresleri açılır.
  2. Giriş yapıldıktan sonra **Çıkış** (`cikis.php`) bağlantısına basılır ve tekrar `index.php` adresine girilmeye çalışılır.
* **Beklenen ve Alınan Sonuç:**
  * Giriş yapılmadan korumalı sayfalara erişilemez; tüm istekler `giris.php?gerekli=1` adresine yönlendirilir.
  * Çıkış yapıldığında oturum ve çerez silinir, `index.php` yeniden giriş ekranına yönlendirir. **Başarılı.**

---

## Test 7 — İki Hesap Arası Yetkisiz Erişim ve Sahiplik Kontrolü
* **Adımlar:**
  1. **Hesap 1 (`emin` / `1234`)** ile giriş yapılır ve bu hesaba ait olan `id = 1` (`Ev Kirası`) kaydının mevcut başlığı, tutarı ve durumu not edilir. Çıkış yapılır.
  2. **Hesap 2 (`misafir` / `misafir`)** ile yeni oturum açılır. Ana listede yalnızca `id = 9..12` arası kayıtların göründüğü kontrol edilir.
  3. `misafir` oturumu aktifken adres çubuğundan `duzenle.php?id=1` sayfası açılmaya çalışılır.
  4. `misafir` oturumunun geçerli CSRF anahtarıyla `duzenle.php` (`id=1`), `sil.php` (`id=1`) ve `durum.php` (`id=1`) adreslerine doğrudan `POST` istekleri gönderilir.
  5. Tekrar `emin` hesabıyla giriş yapılarak veya MySQL üzerinden `id = 1` kaydı kontrol edilir.
* **Beklenen ve Alınan Sonuç:**
  * `misafir` hesabının listesinde `emin`'e ait `id = 1..8` kayıtları görünmez.
  * `duzenle.php?id=1` isteği HTTP `404` ve yetkisiz/bulunamadı mesajı döndürür (`UPDATE` çalışmaz).
  * `sil.php` ve `durum.php` adreslerine gönderilen `id = 1` POST istekleri `index.php?hata=bulunamadi` adresine yönlendirilir.
  * `id = 1` kaydı veritabanında silinmez ve başlık/tutar/durum değerleri hiçbir değişikliğe uğramadan aynen kalır. **Başarılı.**

---

## Test 8 — 6 Haneli E-posta Doğrulama (OTP) ve Google OAuth Güvenli Yönlendirme
* **Adımlar:**
  1. `giris.php?mod=kayit` sekmesinde demo bilgi notunun kaldırıldığı, finans sözlerinin ve Google ile kayıt düğmesinin görüntülendiği kontrol edilir.
  2. Geçerli bilgilerle (`deniz_y`, `deniz@test.local`, şifre `123456`) kayıt formu gönderilir.
  3. Veritabanında `kullanicilar` ve `eposta_dogrulamalar` tabloları kontrol edilir.
  4. `dogrula.php` ekranında önce hatalı bir kod (`000000`), ardından yerel test modunda gösterilen doğru 6 haneli kod girilir.
  5. `google_ayar.php` yokken `google_giris.php` adresi ziyaret edilir.
* **Beklenen ve Alınan Sonuç:**
  * Kayıt formu gönderildiğinde `kullanicilar` tablosuna hemen satır eklenmez; `eposta_dogrulamalar` tablosunda özetlenmiş (hash) 6 haneli kod kaydı oluşturulur ve kullanıcı `dogrula.php` sayfasına yönlendirilir.
  * Hatalı kod (`000000`) reddedilir ve deneme sayacı artırılır.
  * Doğru 6 haneli kod girildiğinde kullanıcı `eposta_dogrulandi = 1` olarak `kullanicilar` tablosuna eklenir, doğrulama kaydı temizlenir ve oturum başlatılarak `index.php` paneline yönlendirilir.
  * `google_ayar.php` yapılandırılmamışken `google_giris.php` hata vermeden `giris.php` sayfasına anlaşılır bir bilgi mesajıyla yönlendirir. **Başarılı.**
