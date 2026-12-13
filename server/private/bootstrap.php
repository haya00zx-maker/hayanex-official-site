<?php
declare(strict_types=1);

ini_set('display_errors','0');
ini_set('zend.exception_ignore_args','1');
date_default_timezone_set('Asia/Tokyo');
set_exception_handler(static function(Throwable $e): void {
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "操作を中止しました。".get_class($e)."\n");
        exit(1);
    }
    error_log('hayanex: '.get_class($e));
    http_response_code(503);
    echo '処理を完了できませんでした。時間をおいて再度お試しください。';
});
spl_autoload_register(static function(string $name): void {
    if (preg_match('/^[A-Za-z0-9]+$/D',$name) && is_file(__DIR__."/lib/$name.php"))
        require_once __DIR__."/lib/$name.php";
});
// Compare canonical paths, including the directory boundary (site vs site-old).
function requireOutsideRoot(string $root, string $path): void {
    $public = $root === '' ? false : realpath($root);
    $target = $path === '' ? false : realpath($path);
    if (!$public || !is_dir($public) || !$target ||
        str_starts_with($target.'/', rtrim($public, '/').'/')) {
        throw new RuntimeException('Unsafe or unresolved deployment path');
    }
}
function settings(): array {
    static $config;
    if (isset($config)) return $config;
    $path=(getenv('HAYANEX_CONFIG',true) ?: __DIR__.'/config.json');
    if (PHP_SAPI !== 'cli') {
        $root = $_SERVER['DOCUMENT_ROOT'] ?? '';
        requireOutsideRoot($root, __DIR__);
        requireOutsideRoot($root, $path);
    }
    if (!is_file($path) || is_link($path) || (fileperms($path)&0077)) throw new RuntimeException();
    $data=json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR);
    if (($data['enabled']??null)!==true || !preg_match('~^https://[a-zA-Z0-9.-]+(:[0-9]+)?$~D',$data['origin']??'')) throw new RuntimeException();
    foreach (['mfa_key','hmac_key'] as $required) {
        $bytes=base64_decode($data[$required]??'',true);
        if ($bytes===false || strlen($bytes)!==32 || $bytes===str_repeat(chr(0),32)) throw new RuntimeException();
    }
    if (hash_equals(base64_decode($data['mfa_key']),base64_decode($data['hmac_key']))) throw new RuntimeException();
    return $config=$data;
}
function keyBytes(string $name): string {
    $bytes=base64_decode(settings()[$name]??'',true);
    if ($bytes===false || strlen($bytes)!==32) throw new RuntimeException();
    return $bytes;
}
function database(): PDO {
    static $db;
    $cfg=settings()['database'];
    return $db??=DatabaseConnection::open($cfg,$cfg['password']);
}
function query(string $sql,array $params=[]): PDOStatement {
    $q=database()->prepare($sql);
    $q->execute($params);
    return $q;
}
function atomic(callable $fn): mixed {
    $db=database();
    $db->beginTransaction();
    try {
        $result=$fn();
        $db->commit();
        return $result;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}
