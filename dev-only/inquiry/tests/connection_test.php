<?php
declare(strict_types=1);
require __DIR__.'/../DatabaseConnection.php';
if (PHP_SAPI !== 'cli' || getenv('HAYANEX_TEST_WRITE_ENABLE') !== 'YES_DISPOSABLE_DB_ONLY') exit(2);
$config = ['user'=>'hayanex_test01','schema'=>'hayanex_http_test'];
$socket = ['socket'=>'/runtime/mysql/mysql.sock'];
foreach ([
    ['user'=>'root'] + $socket,
    ['schema'=>'test;port=1'] + $socket,
    ['host'=>'database.example.invalid'],
    ['host'=>'database.example.invalid'] + $socket,
    ['socket'=>'/tmp/not-a-socket;host=localhost'],
] as $invalid) {
    try {
        DatabaseConnection::open($invalid + $config, 'invalid');
        throw new RuntimeException('Unexpected connection');
    } catch (InvalidArgumentException $e) {
        echo "PASS: rejected invalid configuration before connecting\n";
    }
}
$db = DatabaseConnection::open($config + $socket, (string)getenv('HAYANEX_TEST_DB_PASS'));
if ($db->query('SELECT @@session.time_zone')->fetchColumn() !== '+09:00'
    || $db->query('SELECT @@character_set_client')->fetchColumn() !== 'utf8mb4'
    || $db->getAttribute(PDO::ATTR_EMULATE_PREPARES)) throw new RuntimeException('Session settings');
echo "PASS: socket, charset, native statements and time zone\n";
