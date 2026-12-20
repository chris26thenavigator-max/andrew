<?php
/**
 * CRMS - Database Connection
 * MySQL remains the local default; set DB_DRIVER=pgsql for Render PostgreSQL.
 */
require_once __DIR__ . '/helpers.php';

$dbEnv = static function (string $name, string $default): string {
    $value = getenv($name);
    return $value === false || $value === '' ? $default : $value;
};

$dbDriver = strtolower($dbEnv('DB_DRIVER', 'mysql'));
if (!in_array($dbDriver, ['mysql', 'pgsql'], true)) {
    die('Database connection failed: DB_DRIVER must be mysql or pgsql.');
}

define('DB_DRIVER', $dbDriver);
$dbHost = $dbEnv('DB_HOST', '127.0.0.1');
$dbPort = (int) $dbEnv('DB_PORT', DB_DRIVER === 'pgsql' ? '5432' : '3306');
$dbName = $dbEnv('DB_NAME', 'crms_db');
$dbUser = $dbEnv('DB_USER', 'root');
$dbPass = $dbEnv('DB_PASS', '');
$dbSslMode = $dbEnv('DB_SSLMODE', '');

if (DB_DRIVER === 'pgsql') {
    $databaseUrl = getenv('DATABASE_URL');
    if ($databaseUrl !== false && $databaseUrl !== '') {
        $databaseParts = parse_url($databaseUrl);
        if (
            $databaseParts === false
            || !isset($databaseParts['scheme'], $databaseParts['host'], $databaseParts['user'], $databaseParts['pass'], $databaseParts['path'])
            || !in_array(strtolower($databaseParts['scheme']), ['postgres', 'postgresql'], true)
        ) {
            die('Database connection failed: DATABASE_URL must be a PostgreSQL connection URL.');
        }

        $databaseQuery = [];
        parse_str($databaseParts['query'] ?? '', $databaseQuery);
        $databaseName = ltrim($databaseParts['path'], '/');
        if ($databaseName === '') {
            die('Database connection failed: DATABASE_URL must include a database name.');
        }

        $dbHost = $databaseParts['host'];
        $dbPort = (int) ($databaseParts['port'] ?? 5432);
        $dbName = rawurldecode($databaseName);
        $dbUser = rawurldecode($databaseParts['user']);
        $dbPass = rawurldecode($databaseParts['pass']);
        $dbSslMode = $dbEnv('DB_SSLMODE', (string) ($databaseQuery['sslmode'] ?? ''));
    }
}

define('DB_HOST', $dbHost);
define('DB_PORT', $dbPort);
define('DB_NAME', $dbName);
define('DB_USER', $dbUser);
define('DB_PASS', $dbPass);

$dsn = DB_DRIVER === 'pgsql'
    ? 'pgsql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME
    : 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';

if (DB_DRIVER === 'pgsql' && $dbSslMode !== '') {
    $dsn .= ';sslmode=' . $dbSslMode;
}

$pdoOptions = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

if (DB_DRIVER === 'mysql') {
    $pdoOptions[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
}

try {
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $pdoOptions);

    if (DB_DRIVER === 'mysql') {
        $userTableCheck = $pdo->query("SHOW COLUMNS FROM users LIKE 'is_active'")->fetch();
        if (!$userTableCheck) {
            $pdo->exec("ALTER TABLE users ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER role");
        }

        $pdo->exec("CREATE TABLE IF NOT EXISTS user_payment_methods (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            method_name VARCHAR(40) NOT NULL,
            account_details VARCHAR(255) DEFAULT NULL,
            is_primary TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            UNIQUE KEY unique_owner_method (user_id, method_name, account_details)
        ) ENGINE=InnoDB");

        $tableCheck = $pdo->query("SHOW TABLES LIKE 'vehicles'")->fetchColumn();
        if ($tableCheck) {
            $columnExists = $pdo->query("SHOW COLUMNS FROM vehicles LIKE 'approval_status'")->fetch();
            if (!$columnExists) {
                $pdo->exec("ALTER TABLE vehicles ADD COLUMN approval_status ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending' AFTER status");
                $pdo->exec("UPDATE vehicles SET approval_status = 'Pending' WHERE approval_status IS NULL");
            }
        }
    } else {
        $usersTableExists = $pdo->query("SELECT 1 FROM information_schema.tables WHERE table_schema = current_schema() AND table_name = 'users'")->fetchColumn();
        if (!$usersTableExists) {
            $postgresSchemaPath = __DIR__ . '/database.postgres.sql';
            if (!is_readable($postgresSchemaPath)) {
                die('Database connection failed: PostgreSQL schema file is missing or unreadable.');
            }

            $postgresSchema = file_get_contents($postgresSchemaPath);
            if ($postgresSchema === false) {
                die('Database connection failed: unable to read PostgreSQL schema.');
            }

            $pdo->beginTransaction();
            $pdo->exec($postgresSchema);
            $pdo->commit();
        }

        $userTableCheck = $pdo->query("SELECT 1 FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = 'users' AND column_name = 'is_active'")->fetchColumn();
        if (!$userTableCheck) {
            $pdo->exec('ALTER TABLE users ADD COLUMN is_active SMALLINT NOT NULL DEFAULT 1');
        }

        $pdo->exec("CREATE TABLE IF NOT EXISTS user_payment_methods (
            id INTEGER GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
            user_id INTEGER NOT NULL,
            method_name VARCHAR(40) NOT NULL,
            account_details VARCHAR(255) DEFAULT NULL,
            is_primary SMALLINT NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            UNIQUE (user_id, method_name, account_details)
        )");

        $tableCheck = $pdo->query("SELECT 1 FROM information_schema.tables WHERE table_schema = current_schema() AND table_name = 'vehicles'")->fetchColumn();
        if ($tableCheck) {
            $columnExists = $pdo->query("SELECT 1 FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = 'vehicles' AND column_name = 'approval_status'")->fetchColumn();
            if (!$columnExists) {
                $pdo->exec("ALTER TABLE vehicles ADD COLUMN approval_status VARCHAR(20) NOT NULL DEFAULT 'Pending' CHECK (approval_status IN ('Pending', 'Approved', 'Rejected'))");
                $pdo->exec("UPDATE vehicles SET approval_status = 'Pending' WHERE approval_status IS NULL");
            }
        }
    }

    $legacyMethods = $pdo->query("SELECT id, payment_account FROM users WHERE payment_account IS NOT NULL AND payment_account != ''");
    foreach ($legacyMethods as $row) {
        $exists = $pdo->prepare("SELECT id FROM user_payment_methods WHERE user_id = :user_id AND method_name = :method_name AND account_details = :account_details LIMIT 1");
        $exists->execute([
            'user_id' => (int) $row['id'],
            'method_name' => 'M-Pesa',
            'account_details' => trim((string) $row['payment_account'])
        ]);

        if (!$exists->fetch()) {
            $pdo->prepare("INSERT INTO user_payment_methods (user_id, method_name, account_details, is_primary) VALUES (:user_id, :method_name, :account_details, 1)")
                ->execute([
                    'user_id' => (int) $row['id'],
                    'method_name' => 'M-Pesa',
                    'account_details' => trim((string) $row['payment_account'])
                ]);
        }
    }
} catch (PDOException $e) {
    die("Database connection failed: " . htmlspecialchars($e->getMessage()));
}
