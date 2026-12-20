<?php
/**
 * CRMS - Database Connection
 * Uses PDO with MySQL credentials from environment variables, with XAMPP defaults.
 */
require_once __DIR__ . '/helpers.php';

$dbEnv = static function (string $name, string $default): string {
    $value = getenv($name);
    return $value === false || $value === '' ? $default : $value;
};

define('DB_HOST', $dbEnv('DB_HOST', '127.0.0.1'));
define('DB_PORT', (int) $dbEnv('DB_PORT', '3306'));
define('DB_NAME', $dbEnv('DB_NAME', 'crms_db'));
define('DB_USER', $dbEnv('DB_USER', 'root'));
define('DB_PASS', $dbEnv('DB_PASS', ''));

try {   
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => false,
        ]
    );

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
