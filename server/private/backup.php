<?php
declare(strict_types=1);
// Encrypt an SQL dump or verify and recover it into a NEW private file only.
if (PHP_SAPI!=='cli' || $argc!==5) exit(2);
require __DIR__.'/bootstrap.php';
[, $operation,$passwordPath,$source,$destination]=$argv;
if (!in_array($operation,['seal','open'],true)) throw new InvalidArgumentException();
foreach ([$passwordPath,$source] as $path) {
    if (is_link($path) || !is_file($path) || (fileperms($path)&0077)) throw new RuntimeException();
}
$pass=rtrim(file_get_contents($passwordPath),"\r\n");
if (strlen($pass)<20 || filesize($source)===0) throw new RuntimeException();
$input=fopen($source,'rb');
if (!$input) throw new RuntimeException();
umask(0077);
$output=fopen($destination,'xb');
if (!$output) throw new RuntimeException();
function putBlock($fp,string $s): void {
    if (fwrite($fp,$s)!==strlen($s)) throw new RuntimeException();
}
function getBlock($fp,int $size): string {
    $s=fread($fp,$size);
    if (strlen($s)!==$size) throw new RuntimeException();
    return $s;
}
try {
    $sealing=$operation==='seal';
    if (!$sealing && getBlock($input,4)!=='HXDB') throw new RuntimeException();
    $salt=$sealing?random_bytes(16):getBlock($input,16);
    $key=sodium_crypto_pwhash(32,$pass,$salt,3,64*1024*1024,SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
    sodium_memzero($pass);
    $final=SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
    if ($sealing) {
        [$state,$header]=sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
        putBlock($output,'HXDB'.$salt.$header);
        do {
            $data=fread($input,65536);
            if ($data===false) throw new RuntimeException();
            $tag=feof($input)?$final:0;
            $block=sodium_crypto_secretstream_xchacha20poly1305_push($state,$data,'',$tag);
            putBlock($output,pack('N',strlen($block)).$block);
        } while ($tag!==$final);
    } else {
        $header=getBlock($input,SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
        $state=sodium_crypto_secretstream_xchacha20poly1305_init_pull($header,$key);
        do {
            $size=unpack('N',getBlock($input,4))[1];
            if ($size<17 || $size>65553) throw new RuntimeException();
            $pair=sodium_crypto_secretstream_xchacha20poly1305_pull($state,getBlock($input,$size));
            if ($pair===false) throw new RuntimeException();
            [$data,$tag]=$pair;
            putBlock($output,$data);
        } while ($tag!==$final);
        if (fread($input,1)!=='') throw new RuntimeException();
    }
    if (!fflush($output) || !fsync($output)) throw new RuntimeException();
    sodium_memzero($key);
} catch (Throwable $e) {
    unlink($destination);
    throw $e;
} finally {
    fclose($input);
    fclose($output);
}
