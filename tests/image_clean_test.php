<?php
/** A saved photograph carries nothing hidden, stands the right way up and is not huge. php tests/image_clean_test.php */
if (PHP_SAPI !== 'cli') exit;
define('ROOT_PATH', dirname(__DIR__)); require_once dirname(__DIR__) . '/src/classes/ImageAccess.php';
$pass = $fail = 0; function ok(bool $c, string $w): void { global $pass, $fail; if ($c) { $pass++; echo "ok   $w\n"; } else { $fail++; echo "FAIL $w\n"; } }
$tmp = sys_get_temp_dir() . '/did-img-' . bin2hex(random_bytes(3)); mkdir($tmp);
// a 40 x 20 picture that says "turn me right" (orientation 6) and carries a note about where it was taken
$im = imagecreatetruecolor(40, 20); imagefill($im, 0, 0, imagecolorallocate($im, 200, 30, 30)); ob_start(); imagejpeg($im); $jpg = ob_get_clean();
$ifd = "MM\x00\x2A\x00\x00\x00\x08" . "\x00\x01" . "\x01\x12\x00\x03\x00\x00\x00\x01\x00\x06\x00\x00" . "\x00\x00\x00\x00";
$app1 = "Exif\x00\x00" . $ifd; $seg = "\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1;
$com = 'GPSMARKER 55.9533 N 3.1883 W'; $seg2 = "\xFF\xFE" . pack('n', strlen($com) + 2) . $com;
file_put_contents("$tmp/in.jpg", substr($jpg, 0, 2) . $seg . $seg2 . substr($jpg, 2));
ok(str_contains(file_get_contents("$tmp/in.jpg"), 'GPSMARKER'), 'test file carries a hidden note');
$info = getimagesize("$tmp/in.jpg");
ok(ImageAccess::redraw("$tmp/in.jpg", "$tmp/out.jpg", $info), 'the picture is saved');
$out = getimagesize("$tmp/out.jpg");
ok(!str_contains(file_get_contents("$tmp/out.jpg"), 'GPSMARKER') && !str_contains(file_get_contents("$tmp/out.jpg"), 'Exif'), 'nothing hidden comes with it');
ok($out && $out[0] === 20 && $out[1] === 40, 'it is turned the way up its note said (40x20 became 20x40)');
$big = imagecreatetruecolor(3200, 2400); imagepng($big, "$tmp/big.png");
ok(ImageAccess::redraw("$tmp/big.png", "$tmp/big-out.png", getimagesize("$tmp/big.png")) && getimagesize("$tmp/big-out.png")[0] === 1600 && getimagesize("$tmp/big-out.png")[1] === 1200, 'a large picture is made smaller, in proportion');
file_put_contents("$tmp/fake.jpg", '<?php echo 1;'); ok(!ImageAccess::redraw("$tmp/fake.jpg", "$tmp/fake-out.jpg", @getimagesize("$tmp/fake.jpg")) && !file_exists("$tmp/fake-out.jpg"), 'something that is not a picture is refused');
ok(!ImageAccess::save("$tmp/in.jpg", "$tmp/x.jpg", $info) && !file_exists("$tmp/x.jpg"), 'a file that was not just uploaded is refused');
array_map('unlink', glob("$tmp/*")); rmdir($tmp);
echo "$pass passed, $fail failed\n"; exit($fail ? 1 : 0);
