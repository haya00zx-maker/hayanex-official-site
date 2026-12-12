<?php
declare(strict_types=1);
// Run under a restricted maintenance identity, after checking holds against the external register.
if (PHP_SAPI!=='cli') exit(1);
require __DIR__.'/bootstrap.php';
$days=settings()['retention_days']??null;
if (!is_int($days) || $days<1 || $days>36500) throw new InvalidArgumentException();
$eligible="i.status='completed' AND i.legal_hold=0 AND i.erased_at IS NULL
    AND (SELECT MAX(occurred_at) FROM inquiry_audit_events a WHERE a.inquiry_id=i.id
        AND event_type='status_change' AND new_value='completed') < TIMESTAMPADD(DAY,-?,NOW())
    AND NOT EXISTS(SELECT 1 FROM notification_outbox o WHERE o.inquiry_id=i.id AND o.status NOT IN ('sent','rejected'))";
if ($argc===1) {
    foreach (query("SELECT i.id FROM inquiries i WHERE $eligible ORDER BY i.id",[$days]) as $r)
        echo (int)$r['id']."\n";
    exit;
}
[, $op,$id,$owner,$ref]=array_pad($argv,5,'');
if ($op!=='erase' || !ctype_digit($id) || !ctype_digit($owner) || !preg_match('/^[A-Za-z0-9_-]{6,40}$/D',$ref))
    throw new InvalidArgumentException();
atomic(function() use($eligible,$id,$days,$owner,$ref) {
    if (!query("SELECT id FROM inquiry_staff WHERE id=? AND staff_role='owner' AND is_active=1 FOR UPDATE",[$owner])->fetchColumn())
        throw new RuntimeException();
    if (!query("SELECT i.id FROM inquiries i WHERE i.id=? AND $eligible FOR UPDATE",[$id,$days])->fetchColumn())
        throw new RuntimeException();
    query("UPDATE inquiries SET person_name='',organization_name=NULL,email='',phone=NULL,message='',budget=NULL,
        desired_deadline=NULL,erased_at=NOW() WHERE id=?",[$id]);
    query("UPDATE inquiry_requests SET payload_hash=? WHERE inquiry_id=?",[bin2hex(random_bytes(32)),$id]);
    query('DELETE FROM inquiry_assignments WHERE inquiry_id=?',[$id]);
    query("INSERT INTO inquiry_audit_events(inquiry_id,actor_staff_id,event_type,old_value,new_value)
        VALUES(?,?,'erasure','',?)",[$id,$owner,$ref]);
});
echo "erased\n";
