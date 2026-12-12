<?php
declare(strict_types=1);

/** Aggregate-only screening. Completion is a proxy, never proof of a deletion deadline. */
final class RetentionReview {
    public static function counts(PDO $db, string $before): array {
        if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'hayanex_http_test')
            throw new RuntimeException('Disposable database only');
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $before, $parts)
            || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]))
            throw new InvalidArgumentException('YYYY-MM-DD required');
        $db->exec("SET time_zone='+09:00'");
        $sql = "SELECT COUNT(*) AS completed,
            COUNT(CASE WHEN last_completion IS NULL THEN 1 END) AS missing_history,
            COUNT(CASE WHEN last_completion < ? AND unresolved=0 THEN 1 END) AS review_count,
            COUNT(CASE WHEN last_completion < ? AND unresolved=1 THEN 1 END) AS notification_hold
            FROM (
                SELECT i.id,
                  (SELECT MAX(a.occurred_at) FROM inquiry_audit_events a
                   WHERE a.inquiry_id=i.id AND a.event_type='status_change' AND a.new_value='completed') last_completion,
                  EXISTS(SELECT 1 FROM notification_outbox o WHERE o.inquiry_id=i.id
                         AND o.status NOT IN ('simulated','sent')) unresolved
                FROM inquiries i WHERE i.status='completed'
            ) classified";
        $query = $db->prepare($sql);
        $query->execute([$before,$before]);
        return array_map('intval', $query->fetch(PDO::FETCH_ASSOC));
    }
}
