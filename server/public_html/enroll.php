<?php
declare(strict_types=1);
require dirname(__DIR__).'/private/web.php';
if ($method==='GET') {
    page('職員アカウントの登録・復旧',form('verify').'<label>登録用トークン<input name="token" autocomplete="off" required></label>
    <label>別経路で受け取った確認番号<input type="password" name="proof" autocomplete="off" required></label><button>本人確認に進む</button></form>');
}
if (post('action')==='verify' && !(new InquiryRateLimiter($db))->allow('enroll:'.$_SERVER['REMOTE_ADDR'],keyBytes('hmac_key'),5,900)) reject(429);
if (post('action')==='verify') {
    $digest=hash('sha256',post('token'));
    $target=query('SELECT e.*,s.staff_role FROM enrollment e JOIN inquiry_staff s ON s.id=e.staff_id
        WHERE token_hash=? AND expires_at>NOW() AND s.is_active=0',[$digest])->fetch();
    if (!$target || !hash_equals($target['proof_hash'],hash('sha256',post('proof')))) reject(403);
    if (!session_regenerate_id(true)) throw new RuntimeException();
    $secret=StaffAuth::requiresMfa($target['staff_role'])?StaffTotp::generateSecret():null;
    $staffId=(int)$target['staff_id'];
    $sealed=$secret===null?null:StaffMfaCrypto::encrypt($secret,keyBytes('mfa_key'),$staffId);
    $_SESSION=['csrf'=>randomToken(),'setup'=>[$digest,$staffId,$sealed,time()+300]];
    $second=$secret===null?'':'<p>ご本人の認証アプリに次の鍵を登録してください。5分間有効です。</p><code>'.h($secret).'</code>
        <label>認証コード<input name="code" inputmode="numeric" pattern="[0-9]{6}" required></label>';
    page('ご本人の認証情報を設定',form('activate').$second.'<label>新しいパスワード（12文字以上、UTF-8で72バイト以内）<input type="password" name="password" minlength="12" autocomplete="new-password" required></label><button>登録を確定</button></form>');
}
if (post('action')!=='activate' || !isset($_SESSION['setup'])) reject(403);
[$digest,$staffId,$sealed,$expires]=$_SESSION['setup'];
unset($_SESSION['setup']);
$password=post('password');
if (time()>=$expires || !mb_check_encoding($password,'UTF-8') || mb_strlen($password)<12 || strlen($password)>72) reject(400);
$secret=$sealed===null?null:StaffMfaCrypto::decrypt($sealed,keyBytes('mfa_key'),$staffId);
$counter=$secret===null?null:StaffTotp::verify($secret,post('code'),time());
if ($secret!==null && $counter===null) reject(403);
$hash=StaffAuth::hashPassword($password);
atomic(function() use($digest,$secret,$counter,$hash,$staffId) {
    $row=query('SELECT e.staff_id,s.staff_role FROM enrollment e JOIN inquiry_staff s ON s.id=e.staff_id
        WHERE token_hash=? AND expires_at>NOW() AND s.is_active=0 FOR UPDATE',[$digest])->fetch();
    if (!$row || (int)$row['staff_id']!==$staffId || StaffAuth::requiresMfa($row['staff_role'])!==($secret!==null)) reject(403);
    $id=(int)$row['staff_id'];
    if ($secret!==null) {
        query('INSERT INTO inquiry_staff_mfa(staff_id,encrypted_totp_secret,last_accepted_counter) VALUES(?,?,?)',
            [$id,StaffMfaCrypto::encrypt($secret,keyBytes('mfa_key'),$id),$counter]);
    }
    query('UPDATE inquiry_staff SET password_hash=?,auth_version=auth_version+1,is_active=1,disabled_at=NULL WHERE id=?',[$hash,$id]);
    query('DELETE FROM enrollment WHERE staff_id=?',[$id]);
    query("INSERT INTO staff_events(staff_id,operation,verification_ref) VALUES(?,'activated','self')",[$id]);
});
StaffSessionStorage::logout();
redirect('/staff.php');
