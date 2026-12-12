<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || getenv('HAYANEX_TEST_WRITE_ENABLE') !== 'YES_DISPOSABLE_DB_ONLY') exit(2);
require __DIR__.'/../DatabaseConnection.php';
require __DIR__.'/../RetentionReview.php';
$db = DatabaseConnection::open(['schema'=>'hayanex_http_test','socket'=>'/runtime/mysql/mysql.sock',
    'user'=>getenv('HAYANEX_TEST_DB_USER')], (string)getenv('HAYANEX_TEST_DB_PASS'));
function expect(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo "PASS: $label\n";
}
try {
    RetentionReview::counts($db,'2026-02-30');
    throw new RuntimeException('Invalid date accepted');
} catch (InvalidArgumentException $e) {echo "PASS: impossible date rejected\n";}
$db->beginTransaction();
try {
    $id = (int)$db->query("SELECT id FROM inquiries WHERE status<>'completed' ORDER BY id LIMIT 1 FOR UPDATE")->fetchColumn();
    if (!$id) throw new RuntimeException('Run after HTTP suite');
    $actor=(int)$db->query("SELECT id FROM inquiry_staff WHERE staff_role='owner' LIMIT 1")->fetchColumn();
    $before = RetentionReview::counts($db,'2026-01-01');
    $db->exec("UPDATE inquiries SET status='completed' WHERE id=$id");
    $db->exec("UPDATE notification_outbox SET status='failed' WHERE inquiry_id=$id");
    $insert=$db->prepare("INSERT INTO inquiry_audit_events
      (inquiry_id,actor_staff_id,event_type,old_value,new_value,occurred_at)
      VALUES (?,?,'status_change','reviewing','completed',?)");
    $insert->execute([$id,$actor,'2025-12-31 23:59:59']);
    expect(RetentionReview::counts($db,'2026-01-01')['notification_hold']===$before['notification_hold']+1,'unresolved delivery held');
    $db->exec("UPDATE notification_outbox SET status='simulated' WHERE inquiry_id=$id");
    expect(RetentionReview::counts($db,'2026-01-01')['review_count']===$before['review_count']+1,'completed case counted');
    $insert->execute([$id,$actor,'2026-01-01 00:00:00']);
    expect(RetentionReview::counts($db,'2026-01-01')['review_count']===$before['review_count'],'latest completion and exclusive boundary');
} finally { $db->rollBack(); }
expect(RetentionReview::counts($db,'2026-01-01')===$before,'rollback preserved counts');
