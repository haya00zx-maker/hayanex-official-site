<?php
declare(strict_types=1);

function staffLogin(): never {
    $name=post('login');
    $limiter=new StaffLoginLimiter(database(),keyBytes('hmac_key'));
    $result=$limiter->attempt($name,$_SERVER['REMOTE_ADDR'],function() use($name) {
        $row=query('SELECT id,password_hash,staff_role,is_active,auth_version FROM inquiry_staff
            WHERE staff_login=? FOR UPDATE',[$name])->fetch();
        $passwordOk=StaffAuth::verifyPassword(post('password'),$row['password_hash']??StaffAuth::dummyHash());
        if (!$row || !$row['is_active'] || !$passwordOk) return ['ok'=>false];
        $id=(int)$row['id'];
        $mfa=StaffAuth::requiresMfa($row['staff_role']);
        if ($mfa) {
            $key=query('SELECT encrypted_totp_secret,last_accepted_counter FROM inquiry_staff_mfa WHERE staff_id=? FOR UPDATE',[$id])->fetch();
            if (!$key) return ['ok'=>false];
            $secret=StaffMfaCrypto::decrypt($key['encrypted_totp_secret'],keyBytes('mfa_key'),$id);
            $counter=StaffTotp::verify($secret,post('code'),time(),(int)$key['last_accepted_counter']);
            sodium_memzero($secret);
            if ($counter===null) return ['ok'=>false];
            query('UPDATE inquiry_staff_mfa SET last_accepted_counter=? WHERE staff_id=?',[$counter,$id]);
        }
        query("INSERT INTO staff_events(staff_id,operation,verification_ref) VALUES(?,'login','self')",[$id]);
        return ['ok'=>true,'id'=>$id,'role'=>$row['staff_role'],'version'=>(int)$row['auth_version'],'mfa'=>$mfa];
    });
    if (!$result['ok']) reject($result['limited']?429:401);
    StaffSessionStorage::login($result['id'],$result['role'],true,true,$result['mfa'],time());
    $_SESSION['version']=$result['version'];
    redirect('/staff.php');
}
function currentStaff(bool $lock=false): array {
    $session=StaffSessionStorage::current(time());
    if (!$session) reject(401);
    $id=$session['staff_id'];
    $staff=query('SELECT staff_role,is_active,auth_version FROM inquiry_staff WHERE id=?'.($lock?' FOR UPDATE':''),[$id])->fetch();
    if (!$staff || (int)$staff['auth_version']!==($_SESSION['version']??null)
        || !StaffSessionStorage::authorize(time(),(bool)$staff['is_active'],$staff['staff_role'],'inquiry_view',$id)) reject(401);
    return [$id,$staff['staff_role']];
}
