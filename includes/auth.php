<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once dirname(__DIR__) . '/config/db.php';
require_once __DIR__ . '/functions.php';

/** Минимальный уровень допуска для входа в веб-панель СКУД (L3 Оператор СКУД). */
const PANEL_MIN_RANK = 3;

/**
 * Возвращает данные авторизованного пользователя из БД.
 */
function currentUser(bool $forceRefresh = false): ?array
{
    static $cachedUser = false;

    if (!isset($_SESSION['user_id'])) {
        return null;
    }

    if ($cachedUser !== false && !$forceRefresh) {
        return $cachedUser;
    }

    $pdo = getDB();
    $stmt = $pdo->prepare(
        'SELECT u.*, al.level_rank, al.code AS level_code, al.name AS level_name, al.badge_class
         FROM users u
         INNER JOIN access_levels al ON al.id = u.access_level_id
         WHERE u.id = ?
         LIMIT 1'
    );
    $stmt->execute([(int)$_SESSION['user_id']]);
    $user = $stmt->fetch();

    $cachedUser = $user !== false ? $user : null;
    return $cachedUser;
}

/**
 * Проверяет авторизацию, активность пропуска и право входа в панель СКУД (L3+).
 */
function requireAuth(): array
{
    $user = currentUser();
    if ($user === null) {
        redirect('login.php');
    }

    if ((int)$user['is_active'] !== 1) {
        logoutUser();
        setFlash('danger', 'Ваш электронный пропуск заблокирован. Сессия завершена.');
        redirect('login.php');
    }

    if ((int)$user['level_rank'] < PANEL_MIN_RANK) {
        logoutUser();
        setFlash('danger', 'Недостаточно прав для входа в панель управления.');
        redirect('login.php');
    }

    return $user;
}

/**
 * Проверяет минимальный ранг допуска для доступа к разделу.
 */
function requireMinRank(int $minRank): array
{
    $user = requireAuth();
    if ((int)$user['level_rank'] < $minRank) {
        setFlash('danger', 'Недостаточно прав для доступа к разделу.');
        redirect('index.php');
    }
    return $user;
}

/**
 * Авторизация в веб-панели СКУД (только для L3 и L4).
 *
 * @return array{ok:bool, error:?string}
 */
function attemptLogin(string $login, string $password): array
{
    $login = toLowerUtf8(trim($login));
    if ($login === '' || $password === '') {
        return ['ok' => false, 'error' => 'Введите логин и пароль.'];
    }

    $pdo = getDB();
    $stmt = $pdo->prepare(
        'SELECT u.*, al.level_rank
         FROM users u
         INNER JOIN access_levels al ON al.id = u.access_level_id
         WHERE mb_lower(u.login) = ?
         LIMIT 1'
    );
    $stmt->execute([$login]);
    $user = $stmt->fetch();

    if ($user === false || !password_verify($password, (string)$user['password_hash'])) {
        return ['ok' => false, 'error' => 'Неверный логин или пароль.'];
    }

    if ((int)$user['is_active'] !== 1) {
        return ['ok' => false, 'error' => 'Вход отклонен: пропуск ' . $user['card_uid'] . ' заблокирован.'];
    }

    if ((int)$user['level_rank'] < PANEL_MIN_RANK) {
        return [
            'ok'    => false,
            'error' => 'Недостаточно прав для входа в панель управления.',
        ];
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id'];

    return ['ok' => true, 'error' => null];
}

/**
 * Завершение текущей сессии.
 */
function logoutUser(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool)$params['secure'],
            (bool)$params['httponly']
        );
    }
    session_destroy();
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}
