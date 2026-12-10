<?php
// TYMCZASOWY test tematu maila - usunac zaraz po uzyciu
require_once __DIR__ . '/guest-mail.php';
$z = preg_replace('/[^A-Za-z0-9]/', '', (string) ($_GET['z'] ?? ''));
if ($z === '') { echo "brak"; exit; }
var_dump(willa_mail('marcelhoffman@gmail.com', 'Kupiono bon prezentowy WS-TEST-' . $z . ' - 1 500 zł - Żaneta Źdźbło-Kowalska z Gdańska', '<p>Test tematu ' . $z . '</p>', 'Willa Slonce <noreply@willaslonce.pl>'));
