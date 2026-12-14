<?php
declare(strict_types=1);
// Offline CLI only. Never load config, open a DB, send mail, or write files.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if ($argc < 3) {
    fwrite(STDERR, "Usage: php preflight.php RELEASE_DIR DOCUMENT_ROOT [OTHER_PUBLIC_ROOT ...]\n");
    exit(2);
}
$failed = false;
function checkResult(string $label, bool $ok): void {
    global $failed;
    if (!$ok) $failed = true;
    echo ($ok ? 'PASS ' : 'FAIL ').$label."\n";
}
checkResult('CLI PHP >= 8.3', PHP_VERSION_ID >= 80300);
foreach (['pdo_mysql','mbstring','sodium','json','openssl','session','hash'] as $ext) {
    checkResult($ext, extension_loaded($ext));
}
foreach (['fsync','random_bytes','stream_socket_client'] as $fn) {
    checkResult($fn, function_exists($fn));
}
$release = $argv[1];
$public = $release.'/public_html';
$private = $release.'/private';
$publicReal = realpath($public);
checkResult('document root', $release !== '' && $argv[2] !== '' && is_dir($public)
    && $publicReal !== false && $publicReal === realpath($argv[2]));
checkResult('private sibling', is_dir($private) && !is_link($private) && !is_link($public));
foreach (array_slice($argv, 2) as $index => $root) {
    $base = realpath($root);
    $hidden = realpath($private);
    // An alternate host must not serve the protected site or a subtree.
    if ($index > 0) {
        checkResult('isolated staging root #'.($index+1), $base && $publicReal
            && !str_starts_with($publicReal.'/', rtrim($base,'/').'/')
            && !str_starts_with($base.'/', rtrim($publicReal,'/').'/'));
    }
    checkResult('private outside public root #'.($index+1), $root !== '' && $base && is_dir($base)
        && $hidden && !str_starts_with($hidden.'/', rtrim($base,'/').'/')
        && !str_starts_with($base.'/', $hidden.'/'));
}
foreach (['public_html/.htaccess','public_html/contact.php','public_html/staff.php',
          'public_html/enroll.php','private/web.php','private/schema.sql'] as $file) {
    $path = $release.'/'.$file;
    checkResult($file, is_file($path) && is_readable($path) && !is_link($path));
}
exit($failed ? 1 : 0);
