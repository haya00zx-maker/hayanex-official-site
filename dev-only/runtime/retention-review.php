<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || getenv('HAYANEX_TEST_WRITE_ENABLE') !== 'YES_DISPOSABLE_DB_ONLY') exit(2);
require __DIR__.'/../inquiry/DatabaseConnection.php';
require __DIR__.'/../inquiry/RetentionReview.php';
$db = DatabaseConnection::open(['schema'=>'hayanex_http_test','socket'=>'/runtime/mysql/mysql.sock',
    'user'=>getenv('HAYANEX_TEST_DB_USER')], (string)getenv('HAYANEX_TEST_DB_PASS'));
echo json_encode(RetentionReview::counts($db, $argv[1] ?? ''), JSON_THROW_ON_ERROR)."\n";
