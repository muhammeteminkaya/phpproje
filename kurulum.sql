-- ============================================================================
-- BütçeTakip — Kurulum SQL Dosyası (kurulum.sql)
-- İnternet Programcılığı I — Vize Sonrası Proje Görevi (Güncel Şema)
--
-- İçerik:
--   1. Veritabanı ve tablolar (kullanicilar, harcamalar, eposta_dogrulamalar)
--   2. password_hash() ile özetlenmiş iki farklı test hesabı
--   3. İki hesaba ait farklı örnek harcama kayıtları
--   4. 1. Hafta kontrol sorgu örnekleri (en altta yorum satırları içinde)
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `butcetakip`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `butcetakip`;

SET NAMES utf8mb4;

-- Temiz kurulum için mevcut tabloları bağımlılık sırasına göre kaldır
DROP TABLE IF EXISTS `eposta_dogrulamalar`;
DROP TABLE IF EXISTS `harcamalar`;
DROP TABLE IF EXISTS `kullanicilar`;

-- 1) Kullanıcılar Tablosu
CREATE TABLE `kullanicilar` (
    `id`                INT AUTO_INCREMENT PRIMARY KEY,
    `kullanici_adi`     VARCHAR(30)   NOT NULL UNIQUE,
    `ad_soyad`          VARCHAR(60)   NOT NULL,
    `eposta`            VARCHAR(120)  NULL,
    `google_id`         VARCHAR(64)   NULL UNIQUE,
    `eposta_dogrulandi` TINYINT(1)    NOT NULL DEFAULT 1,
    `sifre_hash`        VARCHAR(255)  NOT NULL,
    `aylik_maas`        DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `aylik_limit`       DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `hedef_ad`          VARCHAR(80)   NOT NULL DEFAULT 'Yeni Bilgisayar & Birikim',
    `hedef_tutar`       DECIMAL(12,2) NOT NULL DEFAULT 30000.00,
    `hedef_biriken`     DECIMAL(12,2) NOT NULL DEFAULT 4500.00,
    `olusturma`         DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2) Harcamalar (Kayıtlar) Tablosu
CREATE TABLE `harcamalar` (
    `id`           INT AUTO_INCREMENT PRIMARY KEY,
    `kullanici_id` INT           NOT NULL,
    `baslik`       VARCHAR(80)   NOT NULL,
    `kategori`     VARCHAR(40)   NOT NULL,
    `tutar`        DECIMAL(12,2) NOT NULL,
    `aciklama`     VARCHAR(250)  NOT NULL DEFAULT '',
    `durum`        ENUM('Ödendi','Ödenecek','Ertelendi') NOT NULL DEFAULT 'Ödenecek',
    `tarih`        DATE          NOT NULL,
    `odeme_tarihi` DATE          NULL,
    `tekrarlayan`  TINYINT(1)    NOT NULL DEFAULT 0,
    `dekont`       VARCHAR(255)  NULL,
    INDEX `idx_kullanici` (`kullanici_id`),
    CONSTRAINT `fk_harcamalar_kullanici`
        FOREIGN KEY (`kullanici_id`) REFERENCES `kullanicilar`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3) Geçici E-posta Doğrulama Kodları (6 Haneli OTP) Tablosu
--    Kayıt (normal veya Google) sırasında kod doğrulanana kadar kullanıcı
--    `kullanicilar` tablosuna eklenmez; yalnızca bu geçici tabloda bekler.
CREATE TABLE `eposta_dogrulamalar` (
    `id`             INT AUTO_INCREMENT PRIMARY KEY,
    `token`          VARCHAR(64)  NOT NULL UNIQUE,
    `eposta`         VARCHAR(120) NOT NULL,
    `kod_hash`       VARCHAR(255) NOT NULL,
    `kayit_tipi`     ENUM('normal','google') NOT NULL DEFAULT 'normal',
    `aday_veri_json` TEXT         NOT NULL,
    `deneme_sayisi`  TINYINT      NOT NULL DEFAULT 0,
    `son_gonderim`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `son_gecerlilik` DATETIME     NOT NULL,
    INDEX `idx_eposta` (`eposta`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4) İki Farklı Test Hesabı (Parolalar PHP password_hash(PASSWORD_DEFAULT) ile üretilmiştir)
--    Hesap 1 -> kullanici_adi: emin    | sifre: 1234
--    Hesap 2 -> kullanici_adi: misafir | sifre: misafir
INSERT INTO `kullanicilar`
    (`id`, `kullanici_adi`, `ad_soyad`, `eposta`, `google_id`, `eposta_dogrulandi`, `sifre_hash`, `aylik_maas`, `aylik_limit`, `hedef_ad`, `hedef_tutar`, `hedef_biriken`)
VALUES
    (1, 'emin',    'Emin Kaya',         'emin@test.local',    NULL, 1, '$2y$10$IORMlw6GJS6AnDphnuMny.ZWBKinvrqLoqlYSOdz3/pnsV88je0ZG', 42000.00, 25000.00, 'MacBook Pro Kumbarası', 45000.00, 12500.00),
    (2, 'misafir', 'Misafir Kullanıcı', 'misafir@test.local', NULL, 1, '$2y$10$rZEY7KXskcKydZN2dNkziulwSAKNKddbgY8kvm6YvXEeBpIclcQQK', 15000.00,  8000.00, 'Yaz Tatili Fonu',       12000.00,  2400.00);

-- 5) Örnek Harcama Kayıtları
--    1..8  -> 1 numaralı test hesabı (emin)
--    9..12 -> 2 numaralı test hesabı (misafir)
INSERT INTO `harcamalar`
    (`id`, `kullanici_id`, `baslik`, `kategori`, `tutar`, `aciklama`, `durum`, `tarih`, `odeme_tarihi`, `tekrarlayan`, `dekont`)
VALUES
    (1,  1, 'Ev Kirası',                   'Kira & Barınma', 14500.00, 'Aralık ayı kira bedeli havale ile ödendi.',  'Ödendi',    '2026-12-01', '2026-12-01', 1, NULL),
    (2,  1, 'Haftalık Market Alışverişi',  'Gıda & Market',   1850.50, 'Temel gıda, manav ve temizlik ürünleri.',    'Ödendi',    '2026-12-02', '2026-12-02', 0, NULL),
    (3,  1, 'Elektrik Faturası',           'Faturalar',        940.00, 'Son ödeme tarihi yaklaştı.',                 'Ödenecek',  '2026-12-05', NULL,         1, NULL),
    (4,  1, 'Fiber İnternet',              'Abonelikler',      379.90, 'Aylık otomatik ödeme talimatı.',             'Ödendi',    '2026-12-02', '2026-12-02', 1, NULL),
    (5,  1, 'Araç Yakıtı',                 'Ulaşım',          1250.00, 'Şehir içi ulaşım için yakıt dolumu.',        'Ödendi',    '2026-12-03', '2026-12-03', 0, NULL),
    (6,  1, 'Doğalgaz Faturası',           'Faturalar',       1120.00, 'Kış dönemi doğalgaz faturası.',              'Ödenecek',  '2026-12-10', NULL,         1, NULL),
    (7,  1, 'Konser Bileti',               'Eğlence & Hobi',  1100.00, 'Ödeme bir sonraki maaşa ertelendi.',         'Ertelendi', '2026-12-18', NULL,         0, NULL),
    (8,  1, 'Geçen Ay Ev Kirası',          'Kira & Barınma', 14500.00, 'Kasım ayı kira ödemesi.',                    'Ödendi',    '2026-11-01', '2026-11-01', 1, NULL),
    (9,  2, 'Yurt Aidatı',                 'Kira & Barınma',  3200.00, 'Aylık öğrenci yurdu ücreti.',                'Ödendi',    '2026-12-01', '2026-12-01', 1, NULL),
    (10, 2, 'Kampüs Yemekhanesi Kartı',    'Gıda & Market',    650.00, 'Aylık yemek kartı bakiye yüklemesi.',        'Ödendi',    '2026-12-02', '2026-12-02', 0, NULL),
    (11, 2, 'Algoritma ve PHP Kitabı',     'Eğitim & Kitap',   420.00, 'Ders kaynağı olarak alındı.',                'Ödendi',    '2026-12-03', '2026-12-03', 0, NULL),
    (12, 2, 'Müzik Aboneliği',             'Abonelikler',       59.99, 'Öğrenci paketi aylık yenileme.',             'Ödenecek',  '2026-12-09', NULL,         1, NULL);

-- ============================================================================
-- 1. Hafta Kontrol Sorguları (phpMyAdmin SQL sekmesinde test için):
--   SELECT * FROM harcamalar;
--   SELECT * FROM harcamalar WHERE id = 1;
-- ============================================================================
