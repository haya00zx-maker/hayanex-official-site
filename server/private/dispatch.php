<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(1);
require __DIR__.'/bootstrap.php';
$cfg=settings();
if (($cfg['delivery_enabled']??false)!==true) throw new RuntimeException('Delivery disabled');
if (!query("SELECT GET_LOCK(CONCAT(DATABASE(),'.outbox'),0)")->fetchColumn()) exit(2);
// An interrupted worker may have submitted DATA. Never retry a stranded claim automatically.
atomic(function() {
    query("INSERT INTO delivery_events(outbox_id,result) SELECT id,'unknown' FROM notification_outbox WHERE status='processing'");
    query("UPDATE notification_outbox SET status='unknown' WHERE status='processing'");
});
for ($i=0;$i<20;$i++) {
    $row=atomic(function() {
        $row=query("SELECT o.id,o.notification_type,o.attempts,i.email,i.receipt_no
            FROM notification_outbox o JOIN inquiries i ON i.id=o.inquiry_id
            WHERE o.status IN ('pending','failed') AND o.attempts<5 AND i.erased_at IS NULL
            AND (o.next_attempt IS NULL OR o.next_attempt<=NOW()) ORDER BY o.id LIMIT 1 FOR UPDATE")->fetch();
        if ($row) query("UPDATE notification_outbox SET status='processing',attempts=attempts+1,claimed_at=NOW() WHERE id=?",[$row['id']]);
        return $row;
    });
    if (!$row) break;
    [$state,$code]=(new MailTransport())->deliver($cfg['smtp'],$row);
    $attempt=(int)$row['attempts']+1;
    if ($state==='failed' && $attempt>=5) $state='rejected';
    atomic(function() use($row,$state,$code,$attempt) {
        $delay=60*(2**($attempt-1));
        query("UPDATE notification_outbox SET status=?,smtp_code=?,next_attempt=IF(?='failed',TIMESTAMPADD(SECOND,?,NOW()),NULL),
            sent_at=IF(?='sent',NOW(),NULL) WHERE id=?",[$state,$code,$state,$delay,$state,$row['id']]);
        query('INSERT INTO delivery_events(outbox_id,result,smtp_code) VALUES(?,?,?)',[$row['id'],$state,$code]);
    });
    echo $state."\n";
}
