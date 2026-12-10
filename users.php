<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

$user    = requireMinRank(3);
$pdo     = getDB();
$isAdmin = (int)$user['level_rank'] >= 4;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf()) {
        setFlash('danger', 'Ошибка проверки токена формы.');
        redirect('users.php');
    }

    $action = (string)($_POST['action'] ?? '');

    if ($action === 'toggle_active') {
        $targetId = (int)($_POST['id'] ?? 0);
        if ($targetId === (int)$user['id']) {
            setFlash('danger', 'Блокировка текущей учетной записи недоступна.');
            redirect('users.php');
        }

        $stmtTarget = $pdo->prepare(
            'SELECT u.id, u.full_name, u.is_active, al.level_rank
             FROM users u
             INNER JOIN access_levels al ON al.id = u.access_level_id
             WHERE u.id = ?'
        );
        $stmtTarget->execute([$targetId]);
        $target = $stmtTarget->fetch();

        if ($target === false) {
            setFlash('danger', 'Пользователь не найден.');
            redirect('users.php');
        }

        if (!$isAdmin && (int)$target['level_rank'] >= 4) {
            setFlash('danger', 'Недостаточно прав для изменения статуса администратора.');
            redirect('users.php');
        }

        $newState = (int)$target['is_active'] === 1 ? 0 : 1;
        $stmtUpd = $pdo->prepare('UPDATE users SET is_active = ? WHERE id = ?');
        $stmtUpd->execute([$newState, $targetId]);

        $msg = $newState === 1
            ? "Пропуск сотрудника «{$target['full_name']}» разблокирован."
            : "Пропуск сотрудника «{$target['full_name']}» заблокирован.";
        setFlash($newState === 1 ? 'success' : 'warning', $msg);
        redirect('users.php');
    }

    if (!$isAdmin) {
        setFlash('danger', 'Недостаточно прав для редактирования пользователей.');
        redirect('users.php');
    }

    if ($action === 'create' || $action === 'update') {
        $id         = (int)($_POST['id'] ?? 0);
        $fullName   = trim((string)($_POST['full_name'] ?? ''));
        $login      = toLowerUtf8(trim((string)($_POST['login'] ?? '')));
        $password   = (string)($_POST['password'] ?? '');
        $position   = trim((string)($_POST['position'] ?? ''));
        $department = trim((string)($_POST['department'] ?? ''));
        $cardUid    = toUpperUtf8(trim((string)($_POST['card_uid'] ?? '')));
        $levelId    = (int)($_POST['access_level_id'] ?? 0);
        $isActive   = isset($_POST['is_active']) ? 1 : 0;

        if ($fullName === '' || $login === '' || $position === '' || $department === '' || $cardUid === '' || !accessLevelExists($pdo, $levelId)) {
            setFlash('danger', 'Заполните все обязательные поля корректно.');
            redirect($action === 'update' ? "users.php?edit={$id}" : 'users.php');
        }

        if (preg_match('/\s/u', $login) || preg_match('/\s/u', $cardUid)) {
            setFlash('danger', 'Логин и номер пропуска не должны содержать пробелы.');
            redirect($action === 'update' ? "users.php?edit={$id}" : 'users.php');
        }

        if ($action === 'create' && strLenUtf8($password) < 4) {
            setFlash('danger', 'Пароль должен содержать минимум 4 символа.');
            redirect('users.php');
        }

        // Защита администратора от самоблокировки и самопонижения прав
        if ($action === 'update' && $id === (int)$user['id']) {
            $isActive = 1;
            $levelId  = (int)$user['access_level_id'];
        }

        try {
            if ($action === 'create') {
                $stmt = $pdo->prepare(
                    'INSERT INTO users (full_name, login, password_hash, position, department, card_uid, access_level_id, is_active)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $fullName,
                    $login,
                    password_hash($password, PASSWORD_DEFAULT),
                    $position,
                    $department,
                    $cardUid,
                    $levelId,
                    $isActive,
                ]);
                setFlash('success', "Пользователь «{$fullName}» добавлен (пропуск {$cardUid}).");
            } else {
                if ($password !== '') {
                    if (strLenUtf8($password) < 4) {
                        setFlash('danger', 'Новый пароль должен содержать минимум 4 символа.');
                        redirect("users.php?edit={$id}");
                    }
                    $stmt = $pdo->prepare(
                        'UPDATE users
                         SET full_name = ?, login = ?, password_hash = ?, position = ?, department = ?,
                             card_uid = ?, access_level_id = ?, is_active = ?
                         WHERE id = ?'
                    );
                    $stmt->execute([
                        $fullName,
                        $login,
                        password_hash($password, PASSWORD_DEFAULT),
                        $position,
                        $department,
                        $cardUid,
                        $levelId,
                        $isActive,
                        $id,
                    ]);
                } else {
                    $stmt = $pdo->prepare(
                        'UPDATE users
                         SET full_name = ?, login = ?, position = ?, department = ?,
                             card_uid = ?, access_level_id = ?, is_active = ?
                         WHERE id = ?'
                    );
                    $stmt->execute([
                        $fullName,
                        $login,
                        $position,
                        $department,
                        $cardUid,
                        $levelId,
                        $isActive,
                        $id,
                    ]);
                }
                if ($stmt->rowCount() === 0) {
                    setFlash('danger', 'Пользователь не найден.');
                } else {
                    setFlash('success', "Данные сотрудника «{$fullName}» обновлены.");
                }
            }
        } catch (PDOException $ex) {
            setFlash('danger', 'Ошибка: логин или номер пропуска уже используется.');
            redirect($action === 'update' ? "users.php?edit={$id}" : 'users.php');
        }

        redirect('users.php');
    }

    if ($action === 'delete') {
        $targetId = (int)($_POST['id'] ?? 0);
        if ($targetId === (int)$user['id']) {
            setFlash('danger', 'Удаление текущей учетной записи недоступно.');
            redirect('users.php');
        }
        $stmt = $pdo->prepare('DELETE FROM users WHERE id = ?');
        $stmt->execute([$targetId]);
        if ($stmt->rowCount() === 0) {
            setFlash('danger', 'Пользователь не найден.');
        } else {
            setFlash('warning', 'Пользователь удален. Записи в журнале сохранены.');
        }
        redirect('users.php');
    }
}

// Фильтры списка пользователей
$filterLevel  = (int)($_GET['level_id'] ?? 0);
$filterStatus = (string)($_GET['status'] ?? '');
$searchQuery  = trim((string)($_GET['q'] ?? ''));

$where  = [];
$params = [];

if ($filterLevel > 0) {
    $where[]  = 'u.access_level_id = ?';
    $params[] = $filterLevel;
}
if ($filterStatus === 'active') {
    $where[] = 'u.is_active = 1';
} elseif ($filterStatus === 'blocked') {
    $where[] = 'u.is_active = 0';
}
if ($searchQuery !== '') {
    $where[]  = '(mb_lower(u.full_name) LIKE ? OR mb_lower(u.login) LIKE ? OR mb_lower(u.card_uid) LIKE ? OR mb_lower(u.department) LIKE ?)';
    $like     = '%' . toLowerUtf8($searchQuery) . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$stmtUsers = $pdo->prepare(
    "SELECT u.*, al.level_rank, al.name AS level_name, al.badge_class
     FROM users u
     INNER JOIN access_levels al ON al.id = u.access_level_id
     {$whereSql}
     ORDER BY al.level_rank DESC, u.full_name ASC"
);
$stmtUsers->execute($params);
$users = $stmtUsers->fetchAll();

$levels = fetchAllLevels($pdo);

$editUser = null;
if ($isAdmin && isset($_GET['edit'])) {
    $stmtEdit = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $stmtEdit->execute([(int)$_GET['edit']]);
    $row = $stmtEdit->fetch();
    $editUser = $row !== false ? $row : null;
}

renderLayoutStart('Пользователи и пропуска', 'users', $user);
?>

<?php if ($editUser !== null): ?>
    <?php $editingSelf = (int)$editUser['id'] === (int)$user['id']; ?>
    <div class="box mb-4">
        <div class="box-header">
            <h2 class="box-title">Редактирование: <?= e($editUser['full_name']) ?></h2>
            <a href="users.php" class="btn btn-sm btn-outline-secondary">Отмена</a>
        </div>
        <div class="box-body">
            <form method="post" action="users.php" class="row g-3">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" value="<?= (int)$editUser['id'] ?>">

                <div class="col-md-5">
                    <label class="form-label small fw-semibold mb-1">ФИО</label>
                    <input type="text" name="full_name" class="form-control form-control-sm" value="<?= e($editUser['full_name']) ?>" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1">Логин</label>
                    <input type="text" name="login" class="form-control form-control-sm mono" value="<?= e($editUser['login']) ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold mb-1">Новый пароль (если нужно сменить)</label>
                    <input type="password" name="password" class="form-control form-control-sm" placeholder="Оставьте пустым">
                </div>

                <div class="col-md-4">
                    <label class="form-label small fw-semibold mb-1">Должность</label>
                    <input type="text" name="position" class="form-control form-control-sm" value="<?= e($editUser['position']) ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold mb-1">Подразделение</label>
                    <input type="text" name="department" class="form-control form-control-sm" value="<?= e($editUser['department']) ?>" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Номер карты</label>
                    <input type="text" name="card_uid" class="form-control form-control-sm mono" value="<?= e($editUser['card_uid']) ?>" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Уровень</label>
                    <?php if ($editingSelf): ?>
                        <input type="hidden" name="access_level_id" value="<?= (int)$editUser['access_level_id'] ?>">
                        <input type="text" class="form-control form-control-sm" value="L<?= (int)$user['level_rank'] ?> (свой)" disabled>
                    <?php else: ?>
                        <select name="access_level_id" class="form-select form-select-sm" required>
                            <?php foreach ($levels as $lvl): ?>
                                <option value="<?= (int)$lvl['id'] ?>" <?= (int)$editUser['access_level_id'] === (int)$lvl['id'] ? 'selected' : '' ?>>
                                    L<?= (int)$lvl['level_rank'] ?> · <?= e($lvl['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>

                <div class="col-12 d-flex justify-content-between align-items-center">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="editUserActive" name="is_active"
                               <?= (int)$editUser['is_active'] === 1 ? 'checked' : '' ?>
                               <?= $editingSelf ? 'disabled' : '' ?>>
                        <label class="form-check-label small" for="editUserActive">Пропуск активен</label>
                    </div>
                    <button type="submit" class="btn btn-dark btn-sm">Сохранить</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<!-- Фильтр пользователей -->
<div class="box mb-4">
    <div class="box-body d-flex justify-content-between align-items-end flex-wrap gap-3">
        <form method="get" action="users.php" class="row g-3 align-items-end flex-grow-1">
            <div class="col-sm-4 col-md-3">
                <label class="form-label small fw-semibold mb-1">Уровень допуска</label>
                <select name="level_id" class="form-select form-select-sm">
                    <option value="0">Все уровни</option>
                    <?php foreach ($levels as $lvl): ?>
                        <option value="<?= (int)$lvl['id'] ?>" <?= $filterLevel === (int)$lvl['id'] ? 'selected' : '' ?>>
                            L<?= (int)$lvl['level_rank'] ?> · <?= e($lvl['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-4 col-md-2">
                <label class="form-label small fw-semibold mb-1">Статус</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">Все</option>
                    <option value="active"  <?= $filterStatus === 'active'  ? 'selected' : '' ?>>Активен</option>
                    <option value="blocked" <?= $filterStatus === 'blocked' ? 'selected' : '' ?>>Заблокирован</option>
                </select>
            </div>
            <div class="col-sm-4 col-md-3">
                <label class="form-label small fw-semibold mb-1">Поиск</label>
                <input type="text" name="q" class="form-control form-control-sm" value="<?= e($searchQuery) ?>" placeholder="ФИО, логин, карта">
            </div>
            <div class="col-auto d-flex gap-2">
                <button type="submit" class="btn btn-dark btn-sm">Найти</button>
                <a href="users.php" class="btn btn-outline-secondary btn-sm">Сброс</a>
            </div>
        </form>

        <?php if ($isAdmin): ?>
            <button class="btn btn-dark btn-sm" data-bs-toggle="modal" data-bs-target="#createUserModal">
                <i class="bi bi-person-plus me-1"></i> Добавить пользователя
            </button>
        <?php endif; ?>
    </div>
</div>

<div class="box">
    <div class="table-responsive">
        <table class="table data-table">
            <thead>
                <tr>
                    <th>Сотрудник</th>
                    <th>Логин</th>
                    <th>Пропуск</th>
                    <th class="col-compact">Уровень допуска</th>
                    <th class="text-center col-compact">Статус</th>
                    <th class="text-end col-compact">Действия</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($users)): ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4">Пользователи не найдены.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($users as $u): ?>
                        <?php
                        $isSelf    = (int)$u['id'] === (int)$user['id'];
                        $canToggle = !$isSelf && ($isAdmin || (int)$u['level_rank'] < 4);
                        $active    = (int)$u['is_active'] === 1;
                        ?>
                        <tr>
                            <td>
                                <div class="fw-medium">
                                    <?= e($u['full_name']) ?>
                                    <?php if ($isSelf): ?>
                                        <span class="text-muted small">(текущий)</span>
                                    <?php endif; ?>
                                </div>
                                <div class="small text-muted"><?= e($u['position']) ?> &middot; <?= e($u['department']) ?></div>
                            </td>
                            <td class="mono small"><?= e($u['login']) ?></td>
                            <td><span class="mono small"><?= e($u['card_uid']) ?></span></td>
                            <td><?= renderLevelBadge((int)$u['level_rank'], (string)$u['level_name'], (string)$u['badge_class']) ?></td>
                            <td class="text-center col-compact"><?= renderActiveBadge((int)$u['is_active'], 'Активен', 'Заблокирован') ?></td>
                            <td class="text-end text-nowrap">
                                <?php if ($canToggle): ?>
                                    <form method="post" action="users.php" class="d-inline">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="toggle_active">
                                        <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                        <button type="submit"
                                                class="btn btn-sm btn-outline-secondary"
                                                title="<?= $active ? 'Заблокировать пропуск' : 'Разблокировать пропуск' ?>">
                                            <i class="bi <?= $active ? 'bi-lock' : 'bi-unlock' ?>"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>

                                <?php if ($isAdmin): ?>
                                    <a href="users.php?edit=<?= (int)$u['id'] ?>" class="btn btn-sm btn-outline-secondary" title="Редактировать">
                                        <i class="bi bi-pencil"></i>
                                    </a>

                                    <?php if (!$isSelf): ?>
                                        <form method="post" action="users.php" class="d-inline">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger"
                                                    data-confirm="Удалить пользователя «<?= e($u['full_name']) ?>»?"
                                                    title="Удалить">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($isAdmin): ?>
<div class="modal fade" id="createUserModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="users.php">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="create">
                <div class="modal-header py-2 px-3">
                    <h5 class="modal-title fs-6 fw-semibold">Новый пользователь</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Закрыть"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold mb-1">ФИО</label>
                        <input type="text" name="full_name" class="form-control form-control-sm" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1">Логин</label>
                            <input type="text" name="login" class="form-control form-control-sm mono" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1">Пароль</label>
                            <input type="password" name="password" class="form-control form-control-sm" placeholder="Мин. 4 символа" required>
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1">Должность</label>
                            <input type="text" name="position" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1">Подразделение</label>
                            <input type="text" name="department" class="form-control form-control-sm" required>
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1">Номер пропуска</label>
                            <input type="text" name="card_uid" class="form-control form-control-sm mono"
                                   value="P-<?= random_int(5000, 9999) ?>" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1">Уровень допуска</label>
                            <select name="access_level_id" class="form-select form-select-sm" required>
                                <?php foreach ($levels as $lvl): ?>
                                    <option value="<?= (int)$lvl['id'] ?>">
                                        L<?= (int)$lvl['level_rank'] ?> · <?= e($lvl['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="newUserActive" name="is_active" checked>
                        <label class="form-check-label small" for="newUserActive">Пропуск активен</label>
                    </div>
                </div>
                <div class="modal-footer py-2 px-3">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Отмена</button>
                    <button type="submit" class="btn btn-dark btn-sm">Создать</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php renderLayoutEnd(); ?>
