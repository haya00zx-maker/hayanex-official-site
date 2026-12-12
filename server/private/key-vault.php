<?php
declare(strict_types=1);
// stdin: passphrase from a protected descriptor. Never include it in command arguments.
if (PHP_SAPI!=='cli' || $argc!==3) exit(2);
require __DIR__.'/bootstrap.php';
$pass=rtrim((string)fgets(STDIN),"\r\n");
if (strlen($pass)<20) throw new InvalidArgumentException();
$mode=$argv[1];
if ($mode==='seal') {
    $salt=random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES);
    $nonce=random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    $clear=keyBytes('mfa_key').keyBytes('hmac_key');
} elseif ($mode==='recover') {
    $data=file_get_contents($argv[2]);
    if (strlen($data)!==124 || substr($data,0,4)!=='HX01') throw new InvalidArgumentException();
    $salt=substr($data,4,16);
    $nonce=substr($data,20,24);
} else throw new InvalidArgumentException();
$key=sodium_crypto_pwhash(32,$pass,$salt,3,64*1024*1024,SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
sodium_memzero($pass);
if ($mode==='seal') {
    $data='HX01'.$salt.$nonce.sodium_crypto_secretbox($clear,$nonce,$key);
    umask(0077);
    $fp=fopen($argv[2],'xb');
    if (!$fp || fwrite($fp,$data)!==strlen($data) || !fclose($fp)) throw new RuntimeException();
} else {
    if (function_exists('stream_isatty') && stream_isatty(STDOUT)) throw new RuntimeException();
    $clear=sodium_crypto_secretbox_open(substr($data,44),$nonce,$key);
    if ($clear===false) throw new RuntimeException();
    echo json_encode(['mfa_key'=>base64_encode(substr($clear,0,32)),
        'hmac_key'=>base64_encode(substr($clear,32))],JSON_THROW_ON_ERROR);
}
sodium_memzero($clear);
sodium_memzero($key);
