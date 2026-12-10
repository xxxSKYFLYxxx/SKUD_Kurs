<?php
declare(strict_types=1);

/**
 * Применяет DDL-схему и заполняет базу тестовыми данными.
 *
 * @return array{levels:int, users:int, objects:int, logs:int}
 */
function initializeAndSeedDatabase(PDO $pdo, bool $dropExisting = false): array
{
    $schemaPath = __DIR__ . '/schema.sql';
    if (!file_exists($schemaPath)) {
        throw new RuntimeException('Файл схемы БД schema.sql не найден.');
    }

    $pdo->exec('PRAGMA foreign_keys = OFF;');

    if ($dropExisting) {
        $pdo->exec('DROP TABLE IF EXISTS access_logs;');
        $pdo->exec('DROP TABLE IF EXISTS protected_objects;');
        $pdo->exec('DROP TABLE IF EXISTS users;');
        $pdo->exec('DROP TABLE IF EXISTS access_levels;');
    }

    $schemaSql = (string)file_get_contents($schemaPath);
    $pdo->exec($schemaSql);
    $pdo->exec('PRAGMA foreign_keys = ON;');

    $existingCount = (int)$pdo->query('SELECT COUNT(*) FROM access_levels')->fetchColumn();
    if ($existingCount > 0) {
        return ['levels' => 0, 'users' => 0, 'objects' => 0, 'logs' => 0];
    }

    $pdo->beginTransaction();
    try {
        // 1. Уровни доступа
        $levels = [
            [1, 'L1_GUEST',    'Гость / Стажер', 'Доступ в общественные зоны и гостевой портал.', 'secondary'],
            [2, 'L2_EMPLOYEE', 'Сотрудник',      'Доступ в рабочие помещения и корпоративные ресурсы.', 'primary'],
            [3, 'L3_SECURITY', 'Оператор СКУД',  'Доступ в служебные зоны, работа с журналом, объектами и пропусками.', 'warning'],
            [4, 'L4_ADMIN',    'Администратор',  'Полный доступ к объектам и администрирование системы.', 'purple'],
        ];

        $stmtLevel = $pdo->prepare(
            'INSERT INTO access_levels (level_rank, code, name, description, badge_class)
             VALUES (?, ?, ?, ?, ?)'
        );
        foreach ($levels as $level) {
            $stmtLevel->execute($level);
        }

        $levelMap = $pdo->query('SELECT code, id FROM access_levels')->fetchAll(PDO::FETCH_KEY_PAIR);

        // 2. Сотрудники и владельцы пропусков (14 записей по всем уровням)
        $users = [
            // L4 - Администраторы
            [
                'full_name'  => 'Соколов Андрей Викторович',
                'login'      => 'admin',
                'password'   => 'admin123',
                'position'   => 'Руководитель отдела ИБ',
                'department' => 'Отдел информационной безопасности',
                'card_uid'   => 'P-4001',
                'level_code' => 'L4_ADMIN',
                'is_active'  => 1,
            ],
            [
                'full_name'  => 'Громов Алексей Николаевич',
                'login'      => 'gromov',
                'password'   => 'admin123',
                'position'   => 'Системный архитектор',
                'department' => 'Отдел инфраструктуры и ЦОД',
                'card_uid'   => 'P-4002',
                'level_code' => 'L4_ADMIN',
                'is_active'  => 1,
            ],

            // L3 - Операторы СКУД
            [
                'full_name'  => 'Морозов Дмитрий Сергеевич',
                'login'      => 'security',
                'password'   => 'guard123',
                'position'   => 'Старший оператор СКУД',
                'department' => 'Служба безопасности',
                'card_uid'   => 'P-3001',
                'level_code' => 'L3_SECURITY',
                'is_active'  => 1,
            ],
            [
                'full_name'  => 'Егоров Павел Владимирович',
                'login'      => 'egorov',
                'password'   => 'guard123',
                'position'   => 'Дежурный инженер СКУД',
                'department' => 'Служба безопасности',
                'card_uid'   => 'P-3002',
                'level_code' => 'L3_SECURITY',
                'is_active'  => 1,
            ],

            // L2 - Сотрудники
            [
                'full_name'  => 'Волкова Елена Алексеевна',
                'login'      => 'employee',
                'password'   => 'user123',
                'position'   => 'Ведущий разработчик',
                'department' => 'Отдел разработки ПО',
                'card_uid'   => 'P-2001',
                'level_code' => 'L2_EMPLOYEE',
                'is_active'  => 1,
            ],
            [
                'full_name'  => 'Смирнов Кирилл Андреевич',
                'login'      => 'smirnov',
                'password'   => 'user123',
                'position'   => 'Инженер по тестированию',
                'department' => 'Отдел контроля качества',
                'card_uid'   => 'P-2002',
                'level_code' => 'L2_EMPLOYEE',
                'is_active'  => 1,
            ],
            [
                'full_name'  => 'Новикова Ольга Игоревна',
                'login'      => 'novikova',
                'password'   => 'user123',
                'position'   => 'Руководитель проектов',
                'department' => 'Проектный офис',
                'card_uid'   => 'P-2003',
                'level_code' => 'L2_EMPLOYEE',
                'is_active'  => 1,
            ],
            [
                'full_name'  => 'Васильев Артем Денисович',
                'login'      => 'vasiliev',
                'password'   => 'user123',
                'position'   => 'DevOps-инженер',
                'department' => 'Отдел эксплуатации',
                'card_uid'   => 'P-2004',
                'level_code' => 'L2_EMPLOYEE',
                'is_active'  => 1,
            ],
            [
                'full_name'  => 'Козлова Татьяна Михайловна',
                'login'      => 'kozlova',
                'password'   => 'user123',
                'position'   => 'Специалист по кадрам',
                'department' => 'Отдел кадров',
                'card_uid'   => 'P-2005',
                'level_code' => 'L2_EMPLOYEE',
                'is_active'  => 1,
            ],
            [
                'full_name'  => 'Кузнецов Максим Павлович',
                'login'      => 'blocked',
                'password'   => 'user123',
                'position'   => 'Бизнес-аналитик',
                'department' => 'Отдел аналитики',
                'card_uid'   => 'P-2099',
                'level_code' => 'L2_EMPLOYEE',
                'is_active'  => 0,
            ],
            [
                'full_name'  => 'Федоров Сергей Олегович',
                'login'      => 'fedorov',
                'password'   => 'user123',
                'position'   => 'Младший разработчик',
                'department' => 'Отдел разработки ПО',
                'card_uid'   => 'P-2098',
                'level_code' => 'L2_EMPLOYEE',
                'is_active'  => 0,
            ],

            // L1 - Гости и стажеры
            [
                'full_name'  => 'Петров Игорь Олегович',
                'login'      => 'guest',
                'password'   => 'guest123',
                'position'   => 'Стажер',
                'department' => 'Учебный центр',
                'card_uid'   => 'P-1001',
                'level_code' => 'L1_GUEST',
                'is_active'  => 1,
            ],
            [
                'full_name'  => 'Орлова Дарья Сергеевна',
                'login'      => 'orlova',
                'password'   => 'guest123',
                'position'   => 'Стажер-аналитик',
                'department' => 'Учебный центр',
                'card_uid'   => 'P-1002',
                'level_code' => 'L1_GUEST',
                'is_active'  => 1,
            ],
            [
                'full_name'  => 'Белов Виктор Романович',
                'login'      => 'belov',
                'password'   => 'guest123',
                'position'   => 'Внешний подрядчик',
                'department' => 'Подрядная организация',
                'card_uid'   => 'P-1003',
                'level_code' => 'L1_GUEST',
                'is_active'  => 1,
            ],
        ];

        $stmtUser = $pdo->prepare(
            'INSERT INTO users (full_name, login, password_hash, position, department, card_uid, access_level_id, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );

        $userMap = [];
        foreach ($users as $u) {
            $stmtUser->execute([
                $u['full_name'],
                $u['login'],
                password_hash($u['password'], PASSWORD_DEFAULT),
                $u['position'],
                $u['department'],
                $u['card_uid'],
                (int)$levelMap[$u['level_code']],
                $u['is_active'],
            ]);
            $userMap[$u['login']] = (int)$pdo->lastInsertId();
        }

        // 3. Защищаемые объекты (физические зоны и цифровые ресурсы)
        $objects = [
            ['Главный турникет (Холл)',          'zone',     '1 этаж, центральный вход', 'L1_GUEST',    'Контрольно-пропускной пункт на входе в здание.', 1],
            ['Переговорная комната №1',          'zone',     '2 этаж, каб. 204',         'L1_GUEST',    'Помещение для встреч и собеседований.', 1],
            ['Гостевой портал и Wi-Fi',          'resource', 'VLAN-10 (Guest)',          'L1_GUEST',    'Справочный портал и гостевая сеть.', 1],
            ['Офис отдела разработки',           'zone',     '3 этаж, каб. 301-310',     'L2_EMPLOYEE', 'Рабочие помещения инженерного отдела.', 1],
            ['Корпоративная база знаний (Wiki)', 'resource', 'intranet.local/wiki',      'L2_EMPLOYEE', 'Внутренняя документация и регламенты.', 1],
            ['Пост охраны и видеонаблюдения',    'zone',     '1 этаж, каб. 102',         'L3_SECURITY', 'Диспетчерская СКУД и мониторинг камер.', 1],
            ['Серверная комната (ЦОД)',          'zone',     'Цокольный этаж, блок Б',   'L3_SECURITY', 'Помещение со стойками серверов и СХД.', 1],
            ['Панель резервного копирования БД', 'resource', 'VLAN-99 (Admin)',          'L4_ADMIN',    'Управление резервными копиями и ключами.', 1],
            ['Архив документации',               'zone',     '4 этаж, каб. 412',         'L4_ADMIN',    'Временно закрыт на плановую инвентаризацию.', 0],
        ];

        $stmtObject = $pdo->prepare(
            'INSERT INTO protected_objects (name, object_type, location, min_access_level_id, description, is_active)
             VALUES (?, ?, ?, ?, ?, ?)'
        );

        $objectIds = [];
        foreach ($objects as $index => $obj) {
            $stmtObject->execute([
                $obj[0],
                $obj[1],
                $obj[2],
                (int)$levelMap[$obj[3]],
                $obj[4],
                $obj[5],
            ]);
            $objectIds[$index + 1] = (int)$pdo->lastInsertId();
        }

        // 4. Журнал событий (19 записей для демонстрации фильтров и пагинации)
        $logs = [
            ['belov',    1, 'P-1003', 'GRANTED', 'Допуск подтвержден (L1).',                             '192.168.10.12', '-1 day -2 hours'],
            ['belov',    2, 'P-1003', 'GRANTED', 'Допуск подтвержден (L1).',                             '192.168.10.18', '-1 day -1 hour'],
            ['orlova',   1, 'P-1002', 'GRANTED', 'Допуск подтвержден (L1).',                             '192.168.10.15', '-18 hours'],
            ['orlova',   5, 'P-1002', 'DENIED',  'Недостаточный уровень допуска (L1 при требуемом L2).', '192.168.10.15', '-17 hours'],
            ['smirnov',  4, 'P-2002', 'GRANTED', 'Допуск подтвержден (L2).',                             '192.168.20.14', '-10 hours'],
            ['novikova', 5, 'P-2003', 'GRANTED', 'Допуск подтвержден (L2).',                             '192.168.20.21', '-9 hours'],
            ['vasiliev', 4, 'P-2004', 'GRANTED', 'Допуск подтвержден (L2).',                             '192.168.20.33', '-8 hours'],
            ['vasiliev', 7, 'P-2004', 'DENIED',  'Недостаточный уровень допуска (L2 при требуемом L3).', '192.168.20.33', '-7 hours'],
            ['kozlova',  2, 'P-2005', 'GRANTED', 'Допуск подтвержден (L2).',                             '192.168.20.51', '-6 hours'],
            ['guest',    1, 'P-1001', 'GRANTED', 'Допуск подтвержден (L1).',                             '192.168.10.15', '-5 hours'],
            ['guest',    4, 'P-1001', 'DENIED',  'Недостаточный уровень допуска (L1 при требуемом L2).', '192.168.10.15', '-4 hours'],
            ['employee', 4, 'P-2001', 'GRANTED', 'Допуск подтвержден (L2).',                             '192.168.20.42', '-3 hours'],
            ['employee', 6, 'P-2001', 'DENIED',  'Недостаточный уровень допуска (L2 при требуемом L3).', '192.168.20.42', '-130 minutes'],
            ['fedorov',  4, 'P-2098', 'DENIED',  'Пропуск заблокирован.',                                '192.168.10.11', '-100 minutes'],
            ['blocked',  1, 'P-2099', 'DENIED',  'Пропуск заблокирован.',                                '192.168.10.11', '-75 minutes'],
            [null,       1, 'P-9999', 'DENIED',  'Незарегистрированный пропуск (P-9999).',               '192.168.10.10', '-55 minutes'],
            ['egorov',   6, 'P-3002', 'GRANTED', 'Допуск подтвержден (L3).',                             '192.168.30.6',  '-40 minutes'],
            ['gromov',   8, 'P-4002', 'GRANTED', 'Допуск подтвержден (L4).',                             '192.168.99.4',  '-25 minutes'],
            ['admin',    9, 'P-4001', 'DENIED',  'Объект закрыт на обслуживание.',                       '192.168.99.2',  '-10 minutes'],
        ];

        $stmtLog = $pdo->prepare(
            'INSERT INTO access_logs (user_id, object_id, card_uid_used, decision, reason, ip_address, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );

        foreach ($logs as $log) {
            $timestamp = date('Y-m-d H:i:s', strtotime($log[6]));
            $uid = $log[0] !== null ? $userMap[$log[0]] : null;
            $stmtLog->execute([
                $uid,
                $objectIds[$log[1]],
                $log[2],
                $log[3],
                $log[4],
                $log[5],
                $timestamp,
            ]);
        }

        $pdo->commit();

        return [
            'levels'  => count($levels),
            'users'   => count($users),
            'objects' => count($objects),
            'logs'    => count($logs),
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
