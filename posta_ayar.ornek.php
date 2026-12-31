<?php
/**
 * BütçeTakip — SMTP E-posta Gönderim Ayarları Şablonu (posta_ayar.ornek.php)
 *
 * Gerçek e-posta doğrulama kodu göndermek için bu dosyanın adını
 * `posta_ayar.php` olarak kopyalayıp kendi Gmail Uygulama Şifrenizi girin.
 * `posta_ayar.php` dosyası .gitignore içindedir; GitHub'a ve ZIP'e eklenmez.
 */

const SMTP_HOST        = 'smtp.gmail.com';
const SMTP_PORT        = 465;              // 465 (SSL) veya 587 (STARTTLS)
const SMTP_KULL        = '';               // Örn: sizinadresiniz@gmail.com
const SMTP_SIFRE       = '';               // Google Hesabı -> Güvenlik -> Uygulama Şifreleri (16 karakter)
const SMTP_GONDEREN_AD = 'BütçeTakip';
