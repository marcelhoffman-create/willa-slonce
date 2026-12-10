<?php
// TYMCZASOWY test poprawki poczty na prawdziwych funkcjach - usunac zaraz po uzyciu
require __DIR__ . '/autopay-config.php';
require_once __DIR__ . '/voucher-lib.php';
require_once __DIR__ . '/guest-mail.php';
require_once __DIR__ . '/autopay-itn.php';
header('Content-Type: text/plain; charset=utf-8');
$z = preg_replace('/[^A-Za-z0-9]/', '', (string) ($_GET['z'] ?? ''));
if ($z === '' || !function_exists('willa_mail')) { echo function_exists('willa_mail') ? "brak" : "stary kod"; exit; }
$o = ['type' => 'voucher', 'email' => 'marcelhoffman@gmail.com', 'name' => 'TEST ' . $z, 'imie' => 'TEST ' . $z, 'nazwisko' => '',
      'phone' => '', 'code' => 'WS-TEST-' . strtoupper(substr($z, 0, 4)), 'token' => str_repeat('0', 32), 'total' => 1, 'validUntil' => '10.12.2027',
      'dla' => 'Ania i Tomek', 'items' => [['name' => 'Bon prezentowy 1 zl', 'qty' => 1]], 'delivery' => 'email', 'sessionId' => 'BON-TEST-' . $z];
$a = guest_send($o, voucher_mail_subject($o) . ' ' . $z, guest_mail_shell('Twój bon prezentowy', voucher_mail_inner($o, WILLA_SITE, WILLA_CONTACT_PHONE, WILLA_CONTACT_EMAIL)));
autopay_admin_paid_email($o);
echo "bon=", var_export($a, true), " admin=wyslany\n";
