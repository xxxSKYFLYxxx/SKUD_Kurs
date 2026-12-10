<?php
declare(strict_types=1);

/**
 * CLI-скрипт пересоздания базы данных и загрузки тестовых данных.
 * Запуск: php database/init_db.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Скрипт предназначен для запуска из командной строки: php database/init_db.php');
}

if (!extension_loaded('pdo_sqlite')) {
    exit("Ошибка: расширение pdo_sqlite не включено в php.ini.\n");
}

require_once __DIR__ . '/seed_data.php';

$dbPath = __DIR__ . '/access_system.sqlite';
if (file_exists($dbPath)) {
    unlink($dbPath);
}

try {
    $pdo = new PDO('sqlite:' . $dbPath, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    $stats = initializeAndSeedDatabase($pdo, true);

    echo "База данных создана: {$dbPath}\n";
    echo "Загружено: уровней - {$stats['levels']}, пользователей - {$stats['users']}, "
       . "объектов - {$stats['objects']}, событий - {$stats['logs']}.\n";
} catch (Throwable $e) {
    exit("Ошибка инициализации БД: " . $e->getMessage() . "\n");
}
