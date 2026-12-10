<?php
// TYMCZASOWY test: temat vs tresc - usunac zaraz po uzyciu
require __DIR__ . '/autopay-config.php';
require_once __DIR__ . '/voucher-lib.php';
require_once __DIR__ . '/guest-mail.php';
header('Content-Type: text/plain; charset=utf-8');
$z = preg_replace('/[^A-Za-z0-9]/', '', (string) ($_GET['z'] ?? ''));
if ($z === '' || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') { echo "brak"; exit; }
$h = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nFrom: Willa Slonce <noreply@willaslonce.pl>\r\n";
$o = ['code' => 'WS-TEST-TEST', 'token' => str_repeat('0', 32), 'total' => 1, 'validUntil' => '10.12.2027', 'dla' => ''];
$bon = guest_mail_shell('Twój bon prezentowy', voucher_mail_inner($o, WILLA_SITE, WILLA_CONTACT_PHONE, WILLA_CONTACT_EMAIL));
$r1 = mail('marcelhoffman@gmail.com', '=?UTF-8?B?' . base64_encode('Zażółć test ' . $z . ' V1') . '?=', '<p>V1: temat zakodowany, prosta treść</p>', $h);
$r2 = mail('marcelhoffman@gmail.com', 'Test ' . $z . ' V2', $bon, $h);
$r3 = mail('marcelhoffman@gmail.com', 'Test ' . $z . ' V3', '<p>V3: link</p><p><a href="https://willaslonce.pl/payment/bon.php?k=' . str_repeat('0', 32) . '">bon</a></p>', $h);
echo "V1=", var_export($r1, true), " V2=", var_export($r2, true), " V3=", var_export($r3, true), " rozmiar bonu=", strlen($bon), "\n";
