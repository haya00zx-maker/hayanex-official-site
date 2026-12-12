<?php
declare(strict_types=1);
// Trusted server operators only. Verification reference points to an external approval record.
if (PHP_SAPI!=='cli') exit(1);
require __DIR__.'/bootstrap.php';
[, $op,$login,$role,$ref]=array_pad($argv,5,'');
if (!in_array($op,['issue','recover','disable'],true) || !preg_match('/^[a-z0-9_-]{3,64}$/D',$login)
    || !in_array($role,['owner','admin','staff'],true) || !preg_match('/^[A-Za-z0-9_-]{6,64}$/D',$ref))
    throw new InvalidArgumentException();
$token=bin2hex(random_bytes(32));
$proof=bin2hex(random_bytes(12));
atomic(function() use($op,$login,$role,$ref,$token,$proof) {
    $row=query('SELECT id,staff_role FROM inquiry_staff WHERE staff_login=? FOR UPDATE',[$login])->fetch();
    $locked=StaffAuth::hashPassword(bin2hex(random_bytes(24)));
    if ($op==='issue') {
        if ($row) throw new LogicException();
        query('INSERT INTO inquiry_staff(staff_login,password_hash,staff_role,is_active) VALUES(?,?,?,0)',[$login,$locked,$role]);
        $id=(int)database()->lastInsertId();
    } else {
        if (!$row || $row['staff_role']!==$role) throw new LogicException();
        $id=(int)$row['id'];
        query('UPDATE inquiry_staff SET password_hash=?,is_active=0,auth_version=auth_version+1,disabled_at=NOW() WHERE id=?',[$locked,$id]);
        query('DELETE FROM enrollment WHERE staff_id=?',[$id]);
        query('DELETE FROM inquiry_staff_mfa WHERE staff_id=?',[$id]);
    }
    if ($op!=='disable') {
        query('INSERT INTO enrollment VALUES(?,?,?,DATE_ADD(NOW(),INTERVAL 30 MINUTE))',
            [$id,hash('sha256',$token),hash('sha256',$proof)]);
    }
    query('INSERT INTO staff_events(staff_id,operation,verification_ref) VALUES(?,?,?)',[$id,$op,$ref]);
});
if ($op!=='disable') echo json_encode(['token'=>$token,'proof'=>$proof],JSON_THROW_ON_ERROR)."\n";
