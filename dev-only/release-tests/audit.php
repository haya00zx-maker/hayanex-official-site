<?php
if (PHP_SAPI!=='cli') exit(1);
require '/runtime/release-package/private/bootstrap.php';
foreach (['inquiry_audit_events','staff_events','delivery_events'] as $table) {
    foreach (["UPDATE $table SET id=id WHERE 1=0","DELETE FROM $table WHERE 1=0"] as $sql) {
        try {
            query($sql);
            throw new RuntimeException('Unexpected privilege');
        } catch (PDOException $e) {
            if (($e->errorInfo[1]??0)!==1142) throw $e;
            echo "PASS: $table read/append only\n";
        }
    }
}
