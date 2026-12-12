<?php
clearstatcache(true);
// Only this isolated test adapter terminates the loopback gateway handshake.
$key=json_decode(file_get_contents('/runtime/gateway.json'),true)['key'];
if (!hash_equals($key,$_SERVER['HTTP_X_HAYANEX_DEV_TLS']??'')) {http_response_code(403);exit;}
$_SERVER['HTTPS']='on';
$_SERVER['HTTP_HOST']='127.0.0.1:24443';
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if (in_array($path,['/staff.php','/enroll.php','/contact.php'],true)) {
    require '/runtime/release-package/public_html'.$path;
    exit;
}
if (in_array($path,["/assets/css/site.css","/service.css"],true)) {
    header("Content-Type: text/css"); readfile("/runtime/release-package/public_html".$path);exit;
}
http_response_code(404);
