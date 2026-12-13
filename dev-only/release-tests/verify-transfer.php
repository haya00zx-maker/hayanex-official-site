<?php
declare(strict_types=1);
// Run before provisioning secrets, sessions or any application data.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if ($argc !== 4 || !preg_match('/^[a-f0-9]{64}$/D', $argv[3])) {
    fwrite(STDERR, "Usage: php verify-transfer.php RELEASE_DIR MANIFEST TRUSTED_SHA256\n");
    exit(2);
}
ini_set('display_errors', '0');
function stopTransfer(): never {
    fwrite(STDERR, "FAIL transfer integrity\n");
    exit(1);
}
set_exception_handler(static function (Throwable $e): void { stopTransfer(); });
$root = realpath($argv[1]);
if (!$root || $root === '/' || $argv[1] === '' || !is_dir($root)
    || !is_file($argv[2]) || is_link($argv[2])) stopTransfer();
$data = file_get_contents($argv[2]);
if ($data === false || !hash_equals($argv[3], hash('sha256', $data))) stopTransfer();
$expected = [];
$dirs = [];
foreach (explode("\n", rtrim($data, "\n")) as $row) {
    if (!preg_match('~^([a-f0-9]{64})  ((?:private|public_html)/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_.-]+)$~D', $row, $m)
        || isset($expected[$m[2]]) || in_array(basename($m[2]), ['.', '..'], true)) stopTransfer();
    $expected[$m[2]] = $m[1];
    for ($dir = dirname($m[2]); $dir !== '.'; $dir = dirname($dir)) $dirs[$dir] = true;
}
if (count($expected) !== 47) stopTransfer();
$tree = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST
);
foreach ($tree as $entry) {
    $name = substr($entry->getPathname(), strlen($root)+1);
    if ($entry->isLink()) stopTransfer();
    if ($entry->isDir() && isset($dirs[$name])) continue;
    if (!isset($expected[$name]) || !$entry->isFile()) stopTransfer();
    if ($entry->getType() !== 'file' || stat($entry->getPathname())['nlink'] !== 1 ||
        hash_file('sha256', $entry->getPathname()) !== $expected[$name]) stopTransfer();
    unset($expected[$name]);
}
if ($expected) stopTransfer();
echo "PASS 47 files verified\n";
