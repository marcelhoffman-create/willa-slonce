<?php
// TYMCZASOWY test: tresc bonu w base64 - usunac zaraz po uzyciu
require __DIR__ . '/autopay-config.php';
require_once __DIR__ . '/voucher-lib.php';
require_once __DIR__ . '/guest-mail.php';
header('Content-Type: text/plain; charset=utf-8');
$z = preg_replace('/[^A-Za-z0-9]/', '', (string) ($_GET['z'] ?? ''));
if ($z === '') { echo "brak"; exit; }
$o = ['code' => 'WS-TEST-TEST', 'token' => str_repeat('0', 32), 'total' => 1, 'validUntil' => '10.12.2027', 'dla' => ''];
$bon = guest_mail_shell('Twój bon prezentowy', voucher_mail_inner($o, WILLA_SITE, WILLA_CONTACT_PHONE, WILLA_CONTACT_EMAIL));
$dl = max(array_map('strlen', explode("\n", $bon)));
$h = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\nFrom: Willa Slonce <noreply@willaslonce.pl>\r\n";
$r = mail('marcelhoffman@gmail.com', 'Test ' . $z . ' V4 base64', chunk_split(base64_encode($bon)), $h);
echo "V4=", var_export($r, true), " najdluzsza linia przed=", $dl, "\n";
