<?php
// No relay. In-memory replies, no messages stored.
if (PHP_SAPI!=='cli') exit(2);
$config=json_decode(file_get_contents('/runtime/release.json'),true)['smtp'];
$ctx=stream_context_create(['ssl'=>['local_cert'=>'/runtime/tls.crt','local_pk'=>'/runtime/tls.key']]);
$server=stream_socket_server('tls://127.0.0.1:2465',$errno,$error,STREAM_SERVER_BIND|STREAM_SERVER_LISTEN,$ctx);
echo "ready\n";
foreach (array_slice($argv,1) as $result) {
    $sock=stream_socket_accept($server,15);
    if (!$sock) exit(3);
    stream_set_timeout($sock,5);
    fwrite($sock,"220 localhost\r\n");
    foreach (['EHLO example.invalid'=>250,'AUTH LOGIN'=>334,base64_encode($config['user'])=>334,
        base64_encode($config['password'])=>235,'MAIL FROM:<noreply@example.invalid>'=>250] as $line=>$code) {
        if (rtrim(fgets($sock))!==$line) exit(4);
        fwrite($sock,"$code ok\r\n");
    }
    if (!preg_match('/^RCPT TO:<(staff|client)@example\.invalid>$/D',trim(fgets($sock)))) exit(5);
    if ($result==='451' || $result==='550') {
        fwrite($sock,"$result refused\r\n");
        fclose($sock);
        continue;
    }
    fwrite($sock,"250 ok\r\n");
    if (trim(fgets($sock))!=='DATA') exit(6);
    fwrite($sock,"354 begin\r\n");
    $data='';
    while (($line=fgets($sock))!==false && $line!==".\r\n") $data.=$line;
    $body=base64_decode(explode("\r\n\r\n",$data,2)[1]??'');
    if (!str_contains($body,'HX-') || str_contains($body,'PRIVATE')) exit(7);
    if ($result==='250') fwrite($sock,"250 accepted\r\n");
    fclose($sock);
}
