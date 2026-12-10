<?php
declare(strict_types=1);

/**
 * Экранирование вывода (защита от XSS).
 */
function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Безопасные UTF-8 обертки (работают даже без расширения mbstring).
 */
function toLowerUtf8(string $value): string
{
    return function_exists('mb_strtolower')
        ? mb_strtolower($value, 'UTF-8')
        : strtolower($value);
}

function toUpperUtf8(string $value): string
{
    return function_exists('mb_strtoupper')
        ? mb_strtoupper($value, 'UTF-8')
        : strtoupper($value);
}

function strLenUtf8(string $value): int
{
    return function_exists('mb_strlen')
        ? mb_strlen($value, 'UTF-8')
        : strlen($value);
}

/**
 * Перенаправление на указанный URL.
 */
function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/**
 * Сохранение одноразового уведомления в сессию.
 */
function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

/**
 * Получение и удаление уведомления из сессии.
 */
function getFlash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

/**
 * Генерация и проверка CSRF-токена для POST-форм.
 */
function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">';
}

function verifyCsrf(): bool
{
    $token = $_POST['csrf_token'] ?? '';
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Форматирование даты и времени.
 */
function formatDateTime(?string $dateTime): string
{
    if (!$dateTime) {
        return '-';
    }
    $ts = strtotime($dateTime);
    return $ts !== false ? date('d.m.Y H:i:s', $ts) : $dateTime;
}

/**
 * Компактный двухстрочный вывод времени и даты для таблиц.
 */
function renderCompactDateTime(?string $dateTime, bool $timeFirst = true): string
{
    if (!$dateTime) {
        return '<span class="mono small text-muted">-</span>';
    }
    $ts = strtotime($dateTime);
    if ($ts === false) {
        return '<span class="mono small text-muted">' . e($dateTime) . '</span>';
    }
    $time = date('H:i:s', $ts);
    $date = date('d.m.Y', $ts);
    $top  = $timeFirst ? $time : $date;
    $sub  = $timeFirst ? $date : $time;

    return '<div class="dt-compact">'
        . '<div class="dt-top mono">' . e($top) . '</div>'
        . '<div class="dt-sub mono">' . e($sub) . '</div>'
        . '</div>';
}

/**
 * Проверка корректности даты формата YYYY-MM-DD.
 */
function isValidDateYmd(string $value): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return false;
    }
    [$y, $m, $d] = array_map('intval', explode('-', $value));
    return checkdate($m, $d, $y);
}

/**
 * Получение IP-адреса клиента.
 */
function getClientIp(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    return $ip === '::1' ? '127.0.0.1' : $ip;
}

/**
 * Экранирование ячеек CSV от инъекции формул в Excel.
 */
function sanitizeCsvCell(mixed $value): string
{
    $str = (string)($value ?? '');
    if ($str !== '' && in_array($str[0], ['=', '+', '@', "\t", "\r"], true)) {
        return "'" . $str;
    }
    return $str;
}

/**
 * Подпись владельца пропуска в журнале (различает удаленного пользователя и неизвестную карту).
 */
function resolveLogUserName(array $log): string
{
    if (!empty($log['full_name'])) {
        return (string)$log['full_name'];
    }
    if (str_starts_with((string)($log['reason'] ?? ''), 'Незарегистрированный')) {
        return 'Неизвестная карта';
    }
    return 'Удаленный пользователь';
}

/**
 * Бейдж уровня доступа.
 */
function renderLevelBadge(int $rank, string $name, string $badgeClass = 'secondary'): string
{
    $allowed = ['secondary', 'primary', 'warning', 'purple', 'info', 'dark'];
    $cls = in_array($badgeClass, $allowed, true) ? $badgeClass : 'secondary';
    return sprintf(
        '<span class="lvl-tag lvl-%s">L%d &middot; %s</span>',
        e($cls),
        $rank,
        e($name)
    );
}

/**
 * Бейдж типа защищаемого объекта.
 */
function renderObjectTypeBadge(string $type): string
{
    if ($type === 'zone') {
        return '<span class="type-tag type-zone">Физическая зона</span>';
    }
    return '<span class="type-tag type-resource">Цифровой ресурс</span>';
}

/**
 * Бейдж результата проверки доступа.
 */
function renderDecisionBadge(string $decision): string
{
    if ($decision === 'GRANTED') {
        return '<span class="state-tag state-ok">Разрешен</span>';
    }
    return '<span class="state-tag state-deny">Запрещен</span>';
}

/**
 * Бейдж статуса активности.
 */
function renderActiveBadge(int $isActive, string $activeLabel = 'Активен', string $inactiveLabel = 'Заблокирован'): string
{
    if ($isActive === 1) {
        return '<span class="state-tag state-ok">' . e($activeLabel) . '</span>';
    }
    return '<span class="state-tag state-deny">' . e($inactiveLabel) . '</span>';
}

/**
 * Получение списка уровней доступа.
 */
function fetchAllLevels(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM access_levels ORDER BY level_rank ASC')->fetchAll();
}

/**
 * Проверка существования уровня доступа по ID.
 */
function accessLevelExists(PDO $pdo, int $levelId): bool
{
    if ($levelId <= 0) {
        return false;
    }
    $stmt = $pdo->prepare('SELECT 1 FROM access_levels WHERE id = ? LIMIT 1');
    $stmt->execute([$levelId]);
    return $stmt->fetchColumn() !== false;
}

/**
 * Основной алгоритм проверки электронного доступа.
 *
 * Последовательность проверок:
 * 1. Идентификация электронного пропуска по card_uid.
 * 2. Проверка активности пропуска и учетной записи (users.is_active = 1).
 * 3. Проверка доступности объекта (protected_objects.is_active = 1).
 * 4. Сравнение уровней допуска (user.level_rank >= object.min_level_rank).
 *
 * Итог проверки фиксируется в таблице access_logs.
 */
function evaluateAccess(PDO $pdo, ?array $targetUser, array $targetObject, string $cardUidUsed): array
{
    $steps = [];
    $decision = 'GRANTED';
    $reason = '';

    if ($targetUser === null) {
        $steps[] = [
            'title'  => '1. Идентификация пропуска',
            'passed' => false,
            'detail' => "Карта {$cardUidUsed} не найдена в реестре.",
        ];
        $steps[] = [
            'title'  => '2. Статус пропуска',
            'passed' => null,
            'detail' => 'Не проверялось.',
        ];
        $steps[] = [
            'title'  => '3. Статус объекта',
            'passed' => (int)$targetObject['is_active'] === 1,
            'detail' => (int)$targetObject['is_active'] === 1
                ? "{$targetObject['name']} - открыт."
                : "{$targetObject['name']} - закрыт на обслуживание.",
        ];
        $steps[] = [
            'title'  => '4. Уровень допуска',
            'passed' => null,
            'detail' => 'Не проверялось.',
        ];

        $decision = 'DENIED';
        $reason = "Незарегистрированный пропуск ({$cardUidUsed}).";
    } else {
        $steps[] = [
            'title'  => '1. Идентификация пропуска',
            'passed' => true,
            'detail' => "{$cardUidUsed} - {$targetUser['full_name']}, {$targetUser['department']}.",
        ];

        $userActive = (int)$targetUser['is_active'] === 1;
        $steps[] = [
            'title'  => '2. Статус пропуска',
            'passed' => $userActive,
            'detail' => $userActive ? 'Активен.' : 'Заблокирован.',
        ];

        $objectActive = (int)$targetObject['is_active'] === 1;
        $steps[] = [
            'title'  => '3. Статус объекта',
            'passed' => $objectActive,
            'detail' => $objectActive
                ? "{$targetObject['name']} - открыт."
                : "{$targetObject['name']} - закрыт на обслуживание.",
        ];

        $userRank = (int)$targetUser['level_rank'];
        $reqRank  = (int)$targetObject['min_level_rank'];
        $rankOk   = $userRank >= $reqRank;

        $steps[] = [
            'title'  => '4. Уровень допуска',
            'passed' => $rankOk,
            'detail' => $rankOk ? 'Пропуск соответствует.' : 'Пропуск не соответствует.',
        ];

        if (!$userActive) {
            $decision = 'DENIED';
            $reason = 'Пропуск заблокирован.';
        } elseif (!$objectActive) {
            $decision = 'DENIED';
            $reason = 'Объект закрыт на обслуживание.';
        } elseif (!$rankOk) {
            $decision = 'DENIED';
            $reason = "Недостаточный уровень допуска (L{$userRank} при требуемом L{$reqRank}).";
        } else {
            $decision = 'GRANTED';
            $reason = "Допуск подтвержден (L{$userRank}).";
        }
    }

    $timestamp = date('Y-m-d H:i:s');
    $ip = getClientIp();

    $stmt = $pdo->prepare(
        'INSERT INTO access_logs (user_id, object_id, card_uid_used, decision, reason, ip_address, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $targetUser !== null ? (int)$targetUser['id'] : null,
        (int)$targetObject['id'],
        $cardUidUsed,
        $decision,
        $reason,
        $ip,
        $timestamp,
    ]);

    return [
        'log_id'    => (int)$pdo->lastInsertId(),
        'decision'  => $decision,
        'reason'    => $reason,
        'steps'     => $steps,
        'user'      => $targetUser,
        'object'    => $targetObject,
        'card_uid'  => $cardUidUsed,
        'ip'        => $ip,
        'timestamp' => $timestamp,
    ];
}
