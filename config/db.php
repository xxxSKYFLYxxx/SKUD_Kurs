<?php
declare(strict_types=1);

define('DB_PATH', dirname(__DIR__) . '/database/access_system.sqlite');
require_once dirname(__DIR__) . '/database/seed_data.php';

/**
 * Возвращает единое PDO-подключение к SQLite.
 * При первом запуске автоматически создает файл БД и заполняет тестовые данные.
 */
function getDB(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        if (!extension_loaded('pdo_sqlite')) {
            http_response_code(500);
            exit(
                '<h2>Не включено расширение PDO SQLite</h2>'
                . '<p>Откройте файл <code>php.ini</code>, раскомментируйте <code>extension_dir = "ext"</code> '
                . 'и <code>extension=pdo_sqlite</code>, затем перезапустите сервер.</p>'
            );
        }

        $dbDir = dirname(DB_PATH);
        if (!is_dir($dbDir)) {
            mkdir($dbDir, 0775, true);
        }

        $needsSeed = !file_exists(DB_PATH) || filesize(DB_PATH) === 0;

        $pdo = new PDO('sqlite:' . DB_PATH, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);

        $pdo->exec('PRAGMA foreign_keys = ON;');

        // Регистронезависимое приведение UTF-8 (кириллица) для SQLite LIKE и сравнений
        $pdo->sqliteCreateFunction('mb_lower', static function (?string $value): string {
            $str = (string)($value ?? '');
            return function_exists('mb_strtolower')
                ? mb_strtolower($str, 'UTF-8')
                : strtolower($str);
        }, 1);

        if ($needsSeed) {
            initializeAndSeedDatabase($pdo, false);
        } else {
            $tableCheck = $pdo->query(
                "SELECT name FROM sqlite_master WHERE type='table' AND name='access_levels'"
            )->fetchColumn();
            if ($tableCheck === false) {
                initializeAndSeedDatabase($pdo, false);
            }
        }
    }

    return $pdo;
}
