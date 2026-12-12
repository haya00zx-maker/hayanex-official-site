<?php
declare(strict_types=1);
// Resolve only after the provider has independently confirmed acceptance or non-acceptance.
if (PHP_SAPI!=='cli' || $argc!==4) exit(2);
require __DIR__.'/bootstrap.php';
[, $id,$decision,$reference]=$argv;
if (!ctype_digit($id) || !in_array($decision,['accepted','not-accepted'],true)
    || !preg_match('/^[A-Za-z0-9_-]{6,40}$/D',$reference)) throw new InvalidArgumentException();
atomic(function() use($id,$decision,$reference) {
    $item=query("SELECT attempts FROM notification_outbox WHERE id=? AND status='unknown' FOR UPDATE",[$id])->fetch();
    if (!$item) throw new LogicException();
    $result=$decision==='accepted'?'sent':($item['attempts']>=5?'rejected':'failed');
    query("UPDATE notification_outbox SET status=?,next_attempt=NULL,sent_at=IF(?='sent',NOW(),NULL) WHERE id=?",[$result,$result,$id]);
    query('INSERT INTO delivery_events(outbox_id,result,verification_ref) VALUES(?,?,?)',[$id,$decision,$reference]);
});
echo "resolved\n";
