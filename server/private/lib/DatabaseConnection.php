<?php
declare(strict_types=1);

/** Supply private server configuration only. No credentials or default remote hosts. */
final class DatabaseConnection {
    public static function open(array $config, #[SensitiveParameter] string $password): PDO {
        $schema = $config['schema'] ?? '';
        $user = $config['user'] ?? '';
        if (!preg_match('/^[a-zA-Z0-9_]{1,64}$/D', $schema)
            || !preg_match('/^[a-zA-Z0-9_]{1,64}$/D', $user)
            || strtolower($user) === 'root' || $password === '') {
            throw new InvalidArgumentException('Database identity required');
        }
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 3,
            PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
            PDO::MYSQL_ATTR_LOCAL_INFILE => false,
        ];
        $socket = $config['socket'] ?? null;
        if ($socket !== null) {
            if (isset($config['host']) || !preg_match('~^/[a-zA-Z0-9_./-]+$~D', $socket)
                || filetype($socket) !== 'socket') throw new InvalidArgumentException('Invalid socket');
            $endpoint = 'unix_socket='.$socket;
        } else {
            $host = $config['host'] ?? '';
            $ca = $config['ca'] ?? '';
            if (!filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
                || !str_contains($host, '.') || !str_starts_with($ca, '/') || !is_readable($ca) || !is_file($ca))
                throw new InvalidArgumentException('Verified TLS endpoint required');
            $options[PDO::MYSQL_ATTR_SSL_CA] = $ca;
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
            $endpoint = 'host='.$host.';port=3306';
        }
        $db = new PDO("mysql:$endpoint;dbname=$schema;charset=utf8mb4", $user, $password, $options);
        if ($socket === null && !$db->query("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->fetchColumn(1))
            throw new RuntimeException('Database transport not encrypted');
        if ($db->query('SELECT DATABASE()')->fetchColumn() !== $schema)
            throw new RuntimeException('Unexpected database');
        $db->exec("SET time_zone='+09:00'");
        return $db;
    }
}
