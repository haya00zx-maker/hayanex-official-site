<?php
declare(strict_types=1);

/** Implicit TLS submission, authenticated via AUTH LOGIN. One recipient per connection. */
final class MailTransport {
    private $stream;
    private bool $submitted=false;
    private int $code=0;

    private function write(string $line): void {
        $data=$line."\r\n";
        while ($data!=='') {
            $n=fwrite($this->stream,$data);
            if (!$n) throw new RuntimeException();
            $data=substr($data,$n);
        }
    }
    private function expect(int ...$codes): void {
        $this->code=0;
        for ($i=0;$i<50;$i++) {
            $line=fgets($this->stream,1024);
            if (!$line || !preg_match('/^([0-9]{3})([ -])/', $line,$parts)) throw new RuntimeException();
            if ($parts[2]===' ') {
                $this->code=(int)$parts[1];
                if (!in_array($this->code,$codes,true)) throw new RuntimeException();
                return;
            }
        }
        throw new RuntimeException();
    }
    public function deliver(array $cfg,array $row): array {
        $staff=$row['notification_type']==='staff_alert';
        $to=$staff?$cfg['staff']:$row['email'];
        $from=$cfg['from'];
        foreach ([$from,$to] as $address) {
            if (!filter_var($address,FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n<>]/',$address)) return ['rejected',null];
        }
        if (!filter_var($cfg['host'],FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)
            || !is_int($cfg['port']) || $cfg['port']<1 || $cfg['port']>65535
            || empty($cfg['user']) || empty($cfg['password'])) throw new InvalidArgumentException();
        $tls=['verify_peer'=>true,'verify_peer_name'=>true,'peer_name'=>$cfg['host'],
              'crypto_method'=>STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT|STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT];
        if (isset($cfg['ca'])) $tls['cafile']=$cfg['ca'];
        $domain=substr(strrchr($from,'@'),1);
        $subject=$staff?'新規お問い合わせの受付':'お問い合わせ受付のご確認';
        $body="受付番号：".$row['receipt_no']."\r\n".($staff?'職員画面でご確認ください。':'お問い合わせを受け付けました。受付は契約成立を意味しません。');
        $message=implode("\r\n",[
            'Date: '.date('r'),"From: <$from>","To: <$to>",
            'Message-ID: <hayanex-'.(int)$row['id'].'@'.$domain.'>',
            'Subject: =?UTF-8?B?'.base64_encode($subject).'?=',
            'MIME-Version: 1.0','Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64','',chunk_split(base64_encode($body),76,"\r\n").'.'
        ]);
        $this->submitted=false;
        $this->code=0;
        try {
            $this->stream=@stream_socket_client('tls://'.$cfg['host'].':'.$cfg['port'],$errno,$error,8,
                STREAM_CLIENT_CONNECT,stream_context_create(['ssl'=>$tls]));
            if (!$this->stream) return ['failed',null];
            stream_set_timeout($this->stream,10);
            $this->expect(220);
            foreach ([["EHLO $domain",250],['AUTH LOGIN',334],[base64_encode($cfg['user']),334],
                [base64_encode($cfg['password']),235],["MAIL FROM:<$from>",250],
                ["RCPT TO:<$to>",250,251],['DATA',354]] as $step) {
                $this->write(array_shift($step));
                $this->expect(...$step);
            }
            $this->submitted=true;
            $this->code=0;
            $this->write($message);
            $this->expect(250);
            return ['sent',250];
        } catch (RuntimeException $e) {
            if ($this->code>=500) return ['rejected',$this->code];
            if ($this->code>=400) return ['failed',$this->code];
            return [$this->submitted?'unknown':'failed',null];
        } finally {
            if (is_resource($this->stream)) fclose($this->stream);
        }
    }
}
