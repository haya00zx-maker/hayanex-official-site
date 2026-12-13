<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';

header('Cache-Control: no-store, private');
header('Content-Type: text/html; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
function h(mixed $v): string {return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function page(string $title,string $body): never {
    echo '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'.h($title).' | ハヤネク</title><link rel="stylesheet" href="/assets/css/site.css"><link rel="stylesheet" href="/service.css"></head><body><main class="service"><a href="/">ハヤネクエンタープライズパートナーズ</a><h1>'.h($title).'</h1>'.$body.'</main></body></html>';
    exit;
}
function reject(int $status): never {
    if (isset($GLOBALS['db']) && $GLOBALS['db']->inTransaction()) $GLOBALS['db']->rollBack();
    http_response_code($status);
    page('処理できませんでした','<p>入力、認証状態、操作権限をご確認ください。</p>');
}
function post(string $field): string {
    $v=$_POST[$field]??'';
    if (!is_string($v)) reject(400);
    return $v;
}
function form(string $action): string {
    return '<form method="post"><input type="hidden" name="csrf" value="'.h($_SESSION['csrf']).'"><input type="hidden" name="action" value="'.h($action).'">';
}
function redirect(string $path): never {header('Location: '.$path,true,303);exit;}
function randomToken(): string {return bin2hex(random_bytes(32));}
$config=settings();
if (($_SERVER['HTTPS']??'')!=='on' || 'https://'.($_SERVER['HTTP_HOST']??'')!==$config['origin']) reject(403);
$method=$_SERVER['REQUEST_METHOD'];
if (!in_array($method,['GET','POST'],true)) reject(405);
$sessions=$config['sessions']??__DIR__.'/sessions';
requireOutsideRoot($_SERVER['DOCUMENT_ROOT'] ?? '', $sessions);
if (!is_dir($sessions) || !is_writable($sessions) || (fileperms($sessions)&0777) !== 0700 ||
    session_save_path($sessions) === false) throw new RuntimeException();
StaffSessionStorage::start(true);
$_SESSION['csrf']??=randomToken();
if ($method==='POST') {
    if (($_SERVER['HTTP_ORIGIN']??'')!==$config['origin'] || !hash_equals($_SESSION['csrf'],post('csrf'))) reject(403);
    if (($_SERVER['CONTENT_LENGTH']??0)>32768) reject(413);
    if (strtolower(trim(explode(';',$_SERVER['CONTENT_TYPE']??'')[0]))!=='application/x-www-form-urlencoded') reject(415);
}
$db=database();
