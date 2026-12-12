<?php
declare(strict_types=1);
/** Transactional local notification sink ONLY. No mail/network transport is implemented. */
final class DevNotificationWorker {
    public function __construct(private PDO $db) {
        if ($db->query('SELECT DATABASE()')->fetchColumn()!=='hayanex_http_test') throw new RuntimeException('Disposable DB only');
    }
    private static function compose(array $row): string {
        $receipt = $row['receipt_no'];
        $email = $row['email'];
        if (!preg_match('/^HX-[0-9]{8}-[0-9]{4,}$/D', $receipt)
            || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || !str_ends_with($email, '@example.invalid')) {
            throw new RuntimeException('Synthetic data required');
        }
        [$recipient, $subject, $text] = match ($row['notification_type']) {
            'staff_alert' => ['staff@example.invalid', '新規受付のお知らせ', '職員画面で内容を確認してください。'],
            'customer_confirmation' => [$email, 'お問い合わせの受付確認', 'この通知は検証用です。正式な受付は成立していません。'],
        };
        $body = "【架空データ】受付番号：".$receipt."\r\n".$text."\r\n";
        $message = implode("\r\n", [
            'From: noreply@example.invalid',
            'To: '.$recipient,
            'Date: '.gmdate('r'),
            'Message-ID: <outbox-'.(int)$row['id'].'@example.invalid>',
            'Subject: =?UTF-8?B?'.base64_encode($subject).'?=',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            '',
            chunk_split(base64_encode($body), 76, "\r\n"),
        ]);
        return json_encode(['receipt'=>$receipt, 'type'=>$row['notification_type'],
            'recipient'=>$recipient, 'message'=>$message], JSON_THROW_ON_ERROR);
    }
    public function once(bool $simulateFailure=false): bool {
        $this->db->beginTransaction();
        try {
            $row=$this->db->query("SELECT o.id,o.notification_type,i.receipt_no,i.email FROM notification_outbox o JOIN inquiries i ON i.id=o.inquiry_id WHERE o.status IN ('pending','failed') AND o.attempts<5 ORDER BY o.id LIMIT 1 FOR UPDATE SKIP LOCKED")->fetch(PDO::FETCH_ASSOC);
            if (!$row) {$this->db->commit();return false;}
            if ($simulateFailure) {
                $this->db->prepare("UPDATE notification_outbox SET status='failed',attempts=attempts+1 WHERE id=?")->execute([$row['id']]);
            } else {
                $payload = self::compose($row);
                $this->db->prepare('INSERT INTO dev_notification_deliveries (outbox_id,payload) VALUES (?,?)')->execute([$row['id'],$payload]);
                $this->db->prepare("UPDATE notification_outbox SET status='simulated',attempts=attempts+1 WHERE id=?")->execute([$row['id']]);
            }
            $this->db->commit();return true;
        } catch (Throwable $e) {if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
}
