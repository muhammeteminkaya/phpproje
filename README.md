# BütçeTakip — Kişisel Harcama ve Bütçe Defteri
**İnternet Programcılığı I — Vize Sonrası Beş Haftalık PHP & MySQL (PDO) Proje Görevi**

---

## 1. Projenin Amacı ve Haftalık Kapsam
**BütçeTakip**, kullanıcıların kira, fatura, market, abonelik, eğitim ve ulaşım gibi kişisel harcamalarını tek bir defterde kayıt altına alabildikleri, aylık bütçe limitlerini, yaklaşan ödemelerini, birikim hedeflerini (kumbara) ve kategori dağılımlarını takip edebildikleri PHP ve MySQL (PDO) tabanlı web uygulamasıdır.

Vize sonrası 5 haftalık görev kapsamında proje tam kapsamlı olarak MySQL veritabanına taşınmıştır:
1. **1. Hafta — Veritabanı ve Tablo Tasarımı (`kurulum.sql`):** `butcetakip` veritabanı altında birincil anahtarlı ve otomatik artan (`AUTO_INCREMENT`) `kullanicilar`, `harcamalar` ve `eposta_dogrulamalar` tabloları oluşturulmuş, `FOREIGN KEY` ilişkisi kurulmuş ve iki farklı hesaba ait örnek kayıtlar `kurulum.sql` dosyasına eklenmiştir. `kullanicilar` tablosunda `google_id` ve `eposta_dogrulandi` alanları yer alır.
2. **2. Hafta — PDO Bağlantısı, Listeleme ve Kayıt Ekleme (`db.php`, `index.php`, `ekle.php`):** MySQL bağlantısı tek dosyada (`db.php`) PDO ile kurulmuştur. `ekle.php` üzerinde PHP taraflı doğrulama ve PDO `prepare()` / `execute()` kullanılarak kayıt ekleme yapılır; tüm çıktılar `guvenli()` (`htmlspecialchars()`) ile yazdırılır.
3. **3. Hafta — Kayıt Güncelleme ve Silme (`duzenle.php`, `sil.php`, `durum.php`):** Kayıtlar `id` üzerinden `SELECT` ile getirilir, form doğrulaması ardından `UPDATE` sorgusuyla güncellenir. Silme işlemi yalnızca `POST` isteği ve CSRF doğrulaması ile `DELETE` sorgusu üzerinden çalışır. Geçersiz veya bulunmayan `id` gönderildiğinde anlaşılır hata mesajı gösterilir.
4. **4. Hafta — Arama, Filtreleme ve Sıralama (`functions.php`, `index.php`):** Başlık/açıklama alanında kelimeyle arama (`LIKE`), kategori/durum/dönem filtreleme ve kodda beyaz listeyle (`siralama_secenekleri()`) belirlenen tarih, kayıt no (`id`) ve tutara göre artan/azalan sıralama birlikte çalışır; seçili değerler formda korunur ve sonuç bulunamadığında bilgi mesajı gösterilir.
5. **5. Hafta — Kullanıcı Girişi, E-posta Doğrulama ve Kayıt Sahipliği (`giris.php`, `dogrula.php`, `auth.php`, `cikis.php`):** Parolalar `password_hash()` ile saklanır ve `password_verify()` ile doğrulanır. Yeni normal kayıtlar ve ilk kez **Google OAuth 2.0** ile giriş yapan kullanıcılar doğrudan `kullanicilar` tablosuna eklenmez; önce `eposta_dogrulamalar` tablosunda 10 dakika geçerli, özetlenmiş (hash) 6 haneli tek kullanımlık kod (OTP) oluşturulur ve `dogrula.php` üzerinden onaylandıktan sonra hesap açılır. Tüm korunan sayfalar başında `auth.php` çağırarak oturum zorunluluğu uygular ve tüm CRUD sorguları `WHERE id = ? AND kullanici_id = ?` ile kayıt sahibini sunucu tarafında kontrol eder.

---

## 1.1 Öne Çıkan Arayüz ve Güvenlik Özellikleri (Botanik Finans)
* **Botanik Finans Tasarımı:** Çam yeşili (`#1d3e35`), sıcak bakır (`#c46d46`), adaçayı (`#7c9689`), gül kumu (`#e7d6cc`) ve keten krem (`#f4f1ea`) paleti ile `html.gece` karanlık modu.
* **Etkileşimli Kumbara Kokpiti (`index.php`):** Hedef katkı kaydırıcısı ile SVG projeksiyon eğrisini ve tahmini hedef ayını canlı güncelleyen kokpit ve 4 kemerli kategori kavanozu.
* **Aylık Harcama Takvimi (`rapor.php`):** Günlük harcama yoğunluk ısı haritası (heatmap) ve ardışık harcamasız gün serisi.
* **Google ile Giriş / Kayıt (OAuth 2.0):** `google_giris.php` ve `google_callback.php` ile saf PHP OAuth 2.0 akışı (`state` CSRF korumalı). Ayar dosyası (`google_ayar.php`) eklenmediğinde güvenli şekilde bilgilendirme mesajı verir.
* **6 Haneli E-posta Doğrulama (OTP):** `posta.php` ile saf PHP SMTP (SSL 465 / STARTTLS 587) üzerinden Botanik HTML e-posta gönderimi, `dogrula.php` üzerinde 6 kutulu kod girişi, yapıştırma desteği, 10 dakikalık geri sayım, 60 sn yeniden gönderim beklemesi ve en fazla 5 hatalı deneme sınırı. Yerelde `posta_ayar.php` yoksa yalnızca `localhost` üzerinde test kodu gösterimi devreye girer.

---

## 2. Klasör ve Dosya Yapısı

```text
phpproje/
│
├── index.php            -> Ana panel: dönem seçici, maaş & özet sayaçları, kumbara, SVG grafik, arama/filtre/sıralama ve kayıt defteri
├── ekle.php             -> Yeni harcama ekleme formu (POST, sunucu taraflı doğrulama, PDO INSERT, dosya yükleme)
├── duzenle.php          -> Mevcut kaydı id ve kullanici_id kontrolüyle getirme, güncelleme (PDO UPDATE) ve geçersiz ID mesajı
├── sil.php              -> Kayıt silme işlemi (yalnızca POST + CSRF + kullanici_id sahiplik kontrolü + PDO DELETE)
├── durum.php            -> Tek tıkla / açılır menüyle ödeme durumu güncelleme (POST + CSRF + sahiplik kontrolü)
├── giris.php            -> Botanik Finans giriş & kayıt ekranı (Google OAuth + e-posta doğrulamalı kayıt + rastgele finans sözleri)
├── dogrula.php          -> 6 haneli e-posta doğrulama (OTP) ekranı (süre sayacı, yeniden gönderme, yerel test modu)
├── google_giris.php     -> Google OAuth 2.0 yetkilendirme başlatıcı (CSRF state)
├── google_callback.php  -> Google OAuth 2.0 dönüş işleyicisi (mevcut hesapta giriş, yeni hesapta OTP'ye yönlendirme)
├── google_ayar.ornek.php-> Google OAuth istemci ayarları şablonu (gerçek google_ayar.php .gitignore ile gizlenir)
├── posta.php            -> Saf PHP SMTP (SSL 465 / STARTTLS 587) e-posta gönderici ve HTML OTP şablonu
├── posta_ayar.ornek.php -> SMTP e-posta ayarları şablonu (gerçek posta_ayar.php .gitignore ile gizlenir)
├── cikis.php            -> Oturumu ve oturum çerezini temizleyerek çıkış yapma
├── auth.php             -> Oturum koruma katmanı (giriş yapmayanları giris.php?gerekli=1 adresine yönlendirir)
├── db.php               -> Tek merkezli PDO MySQL bağlantısı ve otomatik tablo/veri kurucu
├── functions.php        -> Yardımcı fonksiyonlar (OTP, Google OAuth, takvim, kayitlari_filtrele, siralama_secenekleri, güvenlik)
├── veriler.php          -> Varsayılan örnek harcama kayıtları
├── profil.php           -> Profil, aylık maaş (gelir), bütçe limiti ve şifre güncelleme
├── rapor.php            -> Dönem raporu, aylık harcama takvimi (ısı haritası), harcamasız gün serisi ve kategori tablosu
├── indir.php            -> Filtrelenmiş ve sıralanmış kayıtları Excel uyumlu CSV olarak indirme
├── kurulum.sql          -> Temiz MySQL veritabanı şeması (3 tablo), iki test hesabı ve 12 örnek harcama kaydı
├── TESTLER.md           -> Ekleme, güncelleme, silme, arama/filtre/sıralama, yetkisiz erişim ve OTP test adımları
├── README.md            -> Kurulum, bağlantı ayarları, test hesapları ve teknik açıklamalar
├── .gitignore           -> Yerel/hassas dosyaların (db.canli.php, google_ayar.php, posta_ayar.php, zip) depoya girmesini engeller
├── yuklemeler/          -> Yüklenen fatura dekontlarının/fişlerin klasörü (.gitkeep ile takip edilir)
├── parcalar/
│   ├── ust.php          -> Ortak üst şablon, sol ince ikon rayı ve canlı özet üst barı
│   └── alt.php          -> Ortak alt bilgi ve Botanik gece/gündüz tema betiği
└── assets/
    └── style.css        -> Botanik Finans stil dosyası (gündüz + html.gece modu, responsive)
```

---

## 3. XAMPP Kurulum Adımları

1. **XAMPP Control Panel** uygulamasını açıp **Apache** ve **MySQL** servislerini **Start** ile başlatın.
2. Proje klasörünü `C:\xampp\htdocs\phpproje` dizinine kopyalayın.
3. Tarayıcıdan `http://localhost/phpmyadmin` adresine gidip **İçe Aktar (Import)** sekmesinden proje klasöründeki `kurulum.sql` dosyasını seçip çalıştırın (`butcetakip` veritabanı, iki test hesabı ve 12 örnek kayıt kurulur).
   * *Not:* `db.php` ilk açılışta veritabanı veya tablolar yoksa bunları otomatik olarak oluşturma yeteneğine de sahiptir; temiz kurulum için `kurulum.sql` içe aktarılması önerilir.
4. Tarayıcıdan şu adrese gidin:
   ```text
   http://localhost/phpproje/
   ```
   *(Yerel test dışında kendi canlı sunucunuza kuracaksanız, `db.php` ile aynı dizinde `CANLI_DB_HOST`, `CANLI_DB_ADI`, `CANLI_DB_KULL`, `CANLI_DB_SIFRE` sabitlerini tanımlayan bir `db.canli.php` oluşturabilirsiniz; bu dosya `.gitignore` ile depodan hariç tutulur.)*
   *(E-posta doğrulama kodu göndermek için `posta_ayar.ornek.php` dosyasını `posta_ayar.php` olarak kopyalayıp Gmail Uygulama Şifrenizi girebilirsiniz; Google ile giriş için `google_ayar.ornek.php` dosyasını `google_ayar.php` olarak kopyalayıp Client ID/Secret değerlerinizi tanımlayabilirsiniz. İki dosya da `.gitignore` ile korunur.)*

---

## 4. Veritabanı Bağlantı Ayarları (`db.php`)

Projedeki tüm veritabanı işlemleri tek merkezden, [db.php](db.php) içindeki `db()` fonksiyonu üzerinden PDO ile yönetilir. Yerel XAMPP ortamı için varsayılan ayarlar:

| Sabit | Değer | Açıklama |
|---|---|---|
| `YEREL_DB_HOST` | `127.0.0.1` | Yerel MySQL sunucu adresi |
| `YEREL_DB_PORT` | `3306` | XAMPP MySQL port numarası |
| `YEREL_DB_ADI`  | `butcetakip` | Veritabanı adı (`utf8mb4_unicode_ci`) |
| `YEREL_DB_KULL` | `root` | XAMPP varsayılan veritabanı kullanıcısı |
| `YEREL_DB_SIFRE`| `""` (boş) | XAMPP varsayılan parolası |

PDO bağlantı seçenekleri:
* `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION` (Hatalar yakalanabilir istisna olarak fırlar)
* `PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC` (Sorgu sonuçları ilişkisel dizi olarak döner)
* `PDO::ATTR_EMULATE_PREPARES => false` (Gerçek sunucu taraflı hazırlanmış sorgular kullanılır)

---

## 5. Test Hesaplarının Giriş Bilgileri

`kurulum.sql` dosyası yalnızca bu proje için hazırlanmış, birbirinden bağımsız kayıtlara sahip iki doğrulanmış (`eposta_dogrulandi = 1`) test hesabı içerir (depoda gerçek parola veya kişisel veri bulunmaz; giriş ekranındaki demo bilgi notu arayüz sadeleştirmesi kapsamında kaldırılmıştır):

| Kullanıcı Adı | Şifre | Rol / Senaryo | Örnek Kayıtlar |
|---|---|---|---|
| `emin` | `1234` | Çalışan bütçesi (`42.000 ₺` maaş, `25.000 ₺` limit) | `id = 1..8` arası 8 adet harcama kaydı |
| `misafir` | `misafir` | Öğrenci bütçesi (`15.000 ₺` maaş, `8.000 ₺` limit) | `id = 9..12` arası 4 adet harcama kaydı |

---

## 6. Teknik İşleyiş Özeti (Sözlü Açıklama Rehberi)

1. **PDO Bağlantısı Nasıl Çalışır?**
   `db.php` içindeki `db()` fonksiyonu `static $pdo` değişkeni sayesinde istek boyunca tek bir PDO bağlantısı açar ve bağlantıyı tüm sayfalarda (`functions.php` üzerinden) yeniden kullanır. Tüm veri ekleme, okuma, arama, güncelleme ve silme sorguları `prepare()` ve `execute([...])` ile parametreli çalışır; böylece SQL enjeksiyonu engellenir. Sıralama sütunları ise kullanıcıdan doğrudan alınmaz, `siralama_secenekleri()` beyaz listesinden eşleştirilir.
2. **Kullanıcı Oturumu (`$_SESSION`) Nasıl Çalışır?**
   `giris.php` üzerinde `kullanici_dogrula()` fonksiyonu MySQL'den kullanıcının `sifre_hash` sütununu çeker ve `password_verify()` ile doğrular. Doğrulama başarılıysa `session_regenerate_id(true)` ile yeni oturum kimliği üretilir ve `$_SESSION['kullanici_id']` atanır. Korumalı sayfaların en başında bulunan `auth.php`, `$_SESSION['kullanici_id']` boşsa kullanıcıyı `giris.php?gerekli=1` adresine yönlendirir; `cikis.php` ise oturum verisini ve çerezi tamamen siler.
3. **Kayıt Sahipliği Kontrolü Nasıl Çalışır?**
   Her harcama satırı `kullanicilar.id` alanına `kullanici_id` yabancı anahtarıyla bağlıdır. Yeni kayıt eklenirken (`ekle.php`) `kullanici_id` formdan değil doğrudan sunucudaki oturumdan (`auth.php` içindeki `$kullanici_id`) alınır. Listeleme/arama (`kayitlari_filtrele`), görüntüleme/düzenleme (`kayit_getir`, `kayit_guncelle`), durum değiştirme (`kayit_durum_guncelle`) ve silme (`kayit_sil`) işlemlerinin tamamında `WHERE id = ? AND kullanici_id = ?` koşulu zorunlu tutulur. Bu nedenle bir kullanıcı adres çubuğundan veya sahte bir POST isteğiyle başka bir kullanıcının kayıt ID'sini gönderse bile sorgu satır döndürmez ve veritabanında değişiklik yapılmaz.
