<?php
declare(strict_types=1);
require dirname(__DIR__).'/private/web.php';
require dirname(__DIR__).'/private/auth.php';

$action=post('action');
if ($method==='POST' && $action==='logout') {
    StaffSessionStorage::logout();
    redirect('/staff.php');
}
if ($method==='POST' && $action==='login') staffLogin();
if (!StaffSessionStorage::current(time())) {
    if ($method!=='GET' || $_GET) reject(401);
    page('職員ログイン',form('login').'<label>職員ID<input name="login" autocomplete="username" maxlength="64" required></label>
        <label>パスワード<input type="password" name="password" autocomplete="current-password" required></label>
        <label>認証コード（代表者・管理者）<input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6"></label>
        <button>ログイン</button></form><a href="/enroll.php">登録・復旧の手続き</a>');
}
[$actor,$role]=currentStaff();
$nav='<a href="/staff.php">受付一覧</a> '.($role!=='staff'?'<a href="?audit=1">監査・配送状況</a>':'')
    .form('logout').'<button>ログアウト</button></form>';
$statuses=['new'=>'新規','reviewing'=>'確認中','in_progress'=>'対応中','completed'=>'完了','on_hold'=>'保留'];
if (isset($_GET['audit'])) {
    if (!StaffPermissions::can($role,'audit_view') || $method!=='GET') reject(403);
    $html='<h2>通知の状態</h2><ul>';
    $names=['pending'=>'待機','processing'=>'処理中','sent'=>'SMTP受理','failed'=>'再試行待ち','rejected'=>'失敗・要確認','unknown'=>'結果不明・再送停止'];
    foreach (query('SELECT status,COUNT(*) AS n FROM notification_outbox GROUP BY status') as $r)
        $html.='<li>'.h($names[$r['status']]).' '.(int)$r['n'].'件</li>';
    $html.='</ul><h2>要確認の通知（直近100件）</h2><ul>';
    foreach (query("SELECT id,inquiry_id,status,attempts,smtp_code FROM notification_outbox
            WHERE status IN ('unknown','rejected','failed') ORDER BY id DESC LIMIT 100") as $task) {
        $html.='<li>通知番号 '.(int)$task['id'].' 案件 '.(int)$task['inquiry_id'].' '.h($names[$task['status']])
              .' 試行 '.(int)$task['attempts'].'回 SMTP '.h($task['smtp_code']??'応答なし').'</li>';
    }
    $html.='</ul><h2>案件操作（直近100件）</h2><ul>';
    $events=['assignment_change'=>'担当変更','status_change'=>'状況変更','detail_view'=>'詳細閲覧','hold'=>'保存保留変更','erasure'=>'個人情報消去'];
    foreach (query('SELECT inquiry_id,event_type,actor_staff_id,occurred_at FROM inquiry_audit_events ORDER BY id DESC LIMIT 100') as $r)
        $html.='<li>'.h($r['occurred_at']).' 職員 '.(int)$r['actor_staff_id'].' 案件 '.(int)$r['inquiry_id'].' '.h($events[$r['event_type']]).'</li>';
    page('監査・配送状況',$nav.$html.'</ul>');
}
if (isset($_GET['id'])) {
    $id=filter_var($_GET['id'],FILTER_VALIDATE_INT);
    if (!$id || $id<1) reject(400);
    $r=atomic(function() use($id,$method,$action,$statuses) {
        [$actor,$role]=currentStaff(true);
        $row=query('SELECT i.*,a.staff_id FROM inquiries i LEFT JOIN inquiry_assignments a ON i.id=a.inquiry_id
            WHERE i.id=? AND i.erased_at IS NULL'.($role==='staff'?' AND a.staff_id=?':'').' FOR UPDATE',
            $role==='staff'?[$id,$actor]:[$id])->fetch();
        if (!$row) reject(404);
        $event='detail_view'; $old=$new='';
        if ($method==='POST') {
            if ($action==='status') {
                $event='status_change'; $old=$row['status']; $new=post('status');
                if (!isset($statuses[$new])) reject(400);
                if ($old!==post('previous')) reject(409);
                query('UPDATE inquiries SET status=? WHERE id=?',[$new,$id]);
            } elseif ($action==='assign' && StaffPermissions::can($role,'assign')) {
                $event='assignment_change'; $old=(string)$row['staff_id']; $new=post('staff_id');
                if (!ctype_digit($new) || !query('SELECT id FROM inquiry_staff WHERE id=? AND is_active=1 FOR UPDATE',[$new])->fetch()) reject(400);
                query('INSERT INTO inquiry_assignments(inquiry_id,staff_id) VALUES(?,?) ON DUPLICATE KEY UPDATE staff_id=VALUES(staff_id),assigned_at=NOW(6)',[$id,$new]);
            } elseif ($action==='hold' && $role==='owner') {
                $event='hold'; $old=(string)$row['legal_hold']; $new=post('hold');
                if (!in_array($new,['0','1'],true)) reject(400);
                query('UPDATE inquiries SET legal_hold=? WHERE id=?',[$new,$id]);
            } else reject(403);
            if ($old===$new) return $row;
        }
        query('INSERT INTO inquiry_audit_events(inquiry_id,actor_staff_id,event_type,old_value,new_value) VALUES(?,?,?,?,?)',
            [$id,$actor,$event,$old,$new]);
        return $row;
    });
    if ($method==='POST') redirect('/staff.php?id='.$id);
    $html='<dl>';
    $fields=['received_at'=>'受付日時','inquiry_type'=>'区分','client_type'=>'お客様区分','service'=>'事業',
        'person_name'=>'名前','organization_name'=>'会社・団体名','email'=>'メール','phone'=>'電話','message'=>'相談内容',
        'budget'=>'予算','desired_deadline'=>'納期','policy_version'=>'同意版','staff_id'=>'担当職員番号'];
    foreach ($fields as $key=>$label) $html.='<dt>'.$label.'</dt><dd>'.h($r[$key]??'未設定').'</dd>';
    $html.='</dl>'.form('status').'<input type="hidden" name="previous" value="'.h($r['status']).'"><label>対応状況<select name="status">';
    foreach ($statuses as $key=>$label) $html.='<option value="'.$key.'"'.($key===$r['status']?' selected':'').'>'.$label.'</option>';
    $html.='</select></label><button>状況を変更</button></form>';
    if ($role!=='staff') {
        $html.=form('assign').'<label>担当職員<select name="staff_id" required><option value="">選択してください</option>';
        foreach (query('SELECT id,staff_login FROM inquiry_staff WHERE is_active=1 ORDER BY staff_login') as $a)
            $html.='<option value="'.(int)$a['id'].'">'.h($a['staff_login']).'</option>';
        $html.='</select></label><button>担当を変更</button></form>';
    }
    if ($role==='owner') $html.=form('hold').'<button name="hold" value="'.(1-(int)$r['legal_hold']).'">'.($r['legal_hold']?'消去保留を解除':'消去を保留').'</button></form>';
    page($r['receipt_no'],$nav.$html);
}
if ($method!=='GET') reject(400);
$number=filter_var($_GET['page']??1,FILTER_VALIDATE_INT);
$filter=$_GET['status']??null;
if (!$number || $number<1 || $number>100000 || ($filter!==null && (!is_string($filter)||!isset($statuses[$filter])))) reject(400);
$rows=(new StaffInquiryList($db))->listFor($role,$actor,26,($number-1)*25,$filter,true);
$html=$nav.'<nav>';
foreach ($statuses as $key=>$label) $html.='<a href="?status='.$key.'">'.$label.'</a> ';
$html.='</nav><ul>';
foreach (array_slice($rows,0,25) as $r) $html.='<li><a href="?id='.(int)$r['id'].'">'.h($r['receipt_no']).'</a> '.h($statuses[$r['status']]).' '.h($r['received_at']).'</li>';
$html.='</ul>';
$suffix=$filter?'&amp;status='.$filter:'';
if ($number>1) $html.='<a href="?page='.($number-1).$suffix.'">前へ</a> ';
if (count($rows)>25) $html.='<a href="?page='.($number+1).$suffix.'">次へ</a>';
page('お問い合わせ受付一覧',$html);
