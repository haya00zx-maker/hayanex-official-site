<?php
declare(strict_types=1);

// Synthetic identities only. Never use this owner-assisted handoff for real staff.
function credentialAction(PDO $db, array $session): never {
    permitted($db, $session, 'staff_manage');
    $actor = $session['staff_id'];
    $action = submitted('action');
    $pending = $_SESSION['enrollment'] ?? null;
    unset($_SESSION['enrollment']);
    if ($action === 'confirm') {
        if (!$pending || $pending['actor'] !== $actor || $pending['expires'] <= time()
            || !hash_equals($pending['nonce'], submitted('nonce'))) deny(409);
        $counter = StaffTotp::verify($pending['secret'], submitted('code'), time());
        if ($counter === null) deny(400);
    } else {
        if (!isset($_SESSION['credential_ticket']) || !hash_equals($_SESSION['credential_ticket'], submitted('ticket'))) deny(409);
        unset($_SESSION['credential_ticket']);
        $id = null;
        $stamp = null;
        if ($action === 'recover') {
            if (submitted('confirmed') !== 'yes') deny(400);
            $id = filter_var(submitted('staff_id'), FILTER_VALIDATE_INT);
            if (!$id || $id < 1 || $id === $actor) deny(403);
            $target = account($db, $id);
            if (!$target || !$target['active'] || $target['role'] === 'owner') deny(403);
            $role = $target['role'];
            $stamp = $target['account_stamp'];
        } elseif ($action === 'issue') {
            $role = submitted('role');
            if (!in_array($role, ['staff','admin'], true)) deny(400);
        } else deny(400);
        $pending = compact('actor','id','role','stamp');
        if (StaffAuth::requiresMfa($role)) {
            $secret = StaffTotp::generateSecret();
            $nonce = bin2hex(random_bytes(24));
            $_SESSION['enrollment'] = $pending + compact('secret','nonce') + ['expires'=>time()+300];
            page('架空管理者の追加認証', '<p>検証用の認証アプリに次の鍵を登録し、5分以内に確認してください。確認に失敗した場合は最初からやり直してください。</p><code id="setup-key">'.esc($secret).'</code>
                <form method="post" action="/staff/credentials">'.hiddenCsrf().'
                <input type="hidden" name="action" value="confirm">
                <input type="hidden" name="nonce" value="'.$nonce.'">
                <label>確認コード<input name="code" inputmode="numeric" pattern="[0-9]{6}" required></label>
                <button type="submit">登録を確定する</button></form>');
        }
    }
    $id = $pending['id'];
    $role = $pending['role'];
    $password = bin2hex(random_bytes(20));
    $hash = StaffAuth::hashPassword($password);
    $db->beginTransaction();
    try {
        $owner = account($db, $actor, true);
        if (!$owner || !$owner['active'] || $owner['role'] !== 'owner'
            || !hash_equals($_SESSION['account_stamp'], $owner['account_stamp'])) deny(403);
        if ($id === null) {
            $login = 'synthetic-'.bin2hex(random_bytes(8));
            $db->prepare('INSERT INTO inquiry_staff (staff_login,password_hash,staff_role) VALUES (?,?,?)')
                ->execute([$login,$hash,$role]);
            $id = (int)$db->lastInsertId();
            $event = 'issue';
        } else {
            $target = account($db, $id, true);
            if (!$target || !$target['active'] || $target['role'] !== $role
                || !hash_equals($pending['stamp'], $target['account_stamp'])) deny(409);
            $q = $db->prepare('SELECT staff_login FROM inquiry_staff WHERE id=?');
            $q->execute([$id]);
            $login = $q->fetchColumn();
            if (!str_starts_with($login, 'synthetic-')) deny(403);
            $db->prepare('UPDATE inquiry_staff SET password_hash=? WHERE id=?')->execute([$hash,$id]);
            $event = 'recover';
        }
        if (StaffAuth::requiresMfa($role)) {
            $encrypted = StaffMfaCrypto::encrypt($pending['secret'], devSecret('HAYANEX_DEV_MFA_KEY'), $id);
            $db->prepare('INSERT INTO inquiry_staff_mfa (staff_id,encrypted_totp_secret,last_accepted_counter)
                VALUES (?,?,?) ON DUPLICATE KEY UPDATE encrypted_totp_secret=VALUES(encrypted_totp_secret),
                last_accepted_counter=VALUES(last_accepted_counter),enabled_at=NOW(6)')->execute([$id,$encrypted,$counter]);
        }
        $db->prepare('INSERT INTO dev_staff_audit (actor_id,target_id,old_role,new_role,new_active,operation)
            VALUES (?,?,?,?,1,?)')->execute([$actor,$id,$role,$role,$event]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
    page('架空の認証情報を更新しました', '<p>この画面でのみ表示します。再読み込みしないでください。追加認証には次の時間帯のコードを使用してください。</p>
        <dl><dt>職員番号</dt><dd id="issued-id">'.$id.'</dd><dt>スタッフID</dt><dd id="issued-login">'.esc($login).'</dd>
        <dt>検証用パスワード</dt><dd id="issued-password">'.esc($password).'</dd></dl><a href="/staff/accounts">管理画面へ戻る</a>');
}
