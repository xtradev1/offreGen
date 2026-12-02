<?php
require '/home/xavie/offreGen-relances/vendor/autoload.php';
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\SvgWriter;
$url = 'otpauth://totp/Dicta:nina%40exemple.ch?secret=JBSWY3DPEHPK3PXPMAQUETTE&issuer=Dicta';
$qr = new QrCode(data: $url, size: 220, margin: 8);
$r = (new SvgWriter())->write($qr);
file_put_contents(__DIR__ . '/img/qr-maquette.svg', $r->getString());
echo "ok\n";
