<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

$user    = requireAuth();
$pdo     = getDB();
$isAdmin = (int)$user['level_rank'] >= 4;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf()) {
        setFlash('danger', 'Ошибка проверки токена формы.');
        redirect('levels.php');
    }

    if (!$isAdmin) {
        setFlash('danger', 'Недостаточно прав для настройки уровней допуска.');
        redirect('levels.php');
    }

    $action = (string)($_POST['action'] ?? '');

    if ($action === 'update_level') {
        $id          = (int)($_POST['id'] ?? 0);
        $name        = trim((string)($_POST['name'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $badgeClass  = (string)($_POST['badge_class'] ?? 'secondary');
        $allowedCls  = ['secondary', 'primary', 'warning', 'purple', 'info', 'dark'];

        if ($name === '' || !in_array($badgeClass, $allowedCls, true)) {
            setFlash('danger', 'Укажите корректное название и цвет уровня.');
            redirect("levels.php?edit={$id}");
        }

        $stmt = $pdo->prepare('UPDATE access_levels SET name = ?, description = ?, badge_class = ? WHERE id = ?');
        $stmt->execute([$name, $description, $badgeClass, $id]);
        if ($stmt->rowCount() === 0) {
            setFlash('danger', 'Уровень допуска не найден.');
        } else {
            setFlash('success', "Уровень «{$name}» обновлен.");
        }
        redirect('levels.php');
    }
}

$levels = $pdo->query(
    'SELECT al.*,
            (SELECT COUNT(*) FROM users u WHERE u.access_level_id = al.id) AS users_count,
            (SELECT COUNT(*) FROM protected_objects o WHERE o.min_access_level_id = al.id) AS objects_count
     FROM access_levels al
     ORDER BY al.level_rank ASC'
)->fetchAll();

$editLevel = null;
if ($isAdmin && isset($_GET['edit'])) {
    $stmtEdit = $pdo->prepare('SELECT * FROM access_levels WHERE id = ? LIMIT 1');
    $stmtEdit->execute([(int)$_GET['edit']]);
    $row = $stmtEdit->fetch();
    $editLevel = $row !== false ? $row : null;
}

renderLayoutStart('Уровни допуска', 'levels', $user);
?>

<?php if ($editLevel !== null): ?>
    <div class="box mb-4">
        <div class="box-header">
            <h2 class="box-title">Редактирование уровня L<?= (int)$editLevel['level_rank'] ?> (<?= e($editLevel['code']) ?>)</h2>
            <a href="levels.php" class="btn btn-sm btn-outline-secondary">Отмена</a>
        </div>
        <div class="box-body">
            <form method="post" action="levels.php" class="row g-3">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="update_level">
                <input type="hidden" name="id" value="<?= (int)$editLevel['id'] ?>">

                <div class="col-md-4">
                    <label class="form-label small fw-semibold mb-1">Наименование</label>
                    <input type="text" name="name" class="form-control form-control-sm" value="<?= e($editLevel['name']) ?>" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1">Цвет метки</label>
                    <select name="badge_class" class="form-select form-select-sm">
                        <?php
                        $colors = [
                            'secondary' => 'Серый',
                            'primary'   => 'Синий',
                            'warning'   => 'Янтарный',
                            'purple'    => 'Фиолетовый',
                            'info'      => 'Голубой',
                            'dark'      => 'Графитовый',
                        ];
                        foreach ($colors as $k => $label): ?>
                            <option value="<?= e($k) ?>" <?= $editLevel['badge_class'] === $k ? 'selected' : '' ?>>
                                <?= e($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-5">
                    <label class="form-label small fw-semibold mb-1">Описание</label>
                    <input type="text" name="description" class="form-control form-control-sm" value="<?= e($editLevel['description']) ?>">
                </div>
                <div class="col-12 text-end">
                    <button type="submit" class="btn btn-dark btn-sm">Сохранить</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<!-- Справочник уровней -->
<div class="box mb-4">
    <div class="box-header">
        <h2 class="box-title">Иерархия уровней доступа</h2>
    </div>
    <div class="table-responsive">
        <table class="table data-table">
            <thead>
                <tr>
                    <th class="text-center col-compact">Ранг</th>
                    <th>Код</th>
                    <th>Уровень</th>
                    <th>Описание</th>
                    <th class="text-center">Пользователи</th>
                    <th class="text-center">Объекты</th>
                    <?php if ($isAdmin): ?>
                        <th class="text-end">Действия</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($levels as $lvl): ?>
                    <tr>
                        <td class="mono fw-semibold text-center col-compact"><?= (int)$lvl['level_rank'] ?></td>
                        <td class="mono small text-muted"><?= e($lvl['code']) ?></td>
                        <td><?= renderLevelBadge((int)$lvl['level_rank'], (string)$lvl['name'], (string)$lvl['badge_class']) ?></td>
                        <td class="small text-muted"><?= e($lvl['description']) ?></td>
                        <td class="text-center small"><?= (int)$lvl['users_count'] ?></td>
                        <td class="text-center small"><?= (int)$lvl['objects_count'] ?></td>
                        <?php if ($isAdmin): ?>
                            <td class="text-end">
                                <a href="levels.php?edit=<?= (int)$lvl['id'] ?>" class="btn btn-sm btn-outline-secondary" title="Редактировать">
                                    <i class="bi bi-pencil"></i>
                                </a>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Матрица полномочий -->
<div class="box">
    <div class="box-header">
        <h2 class="box-title">Разграничение прав по уровням</h2>
    </div>
    <div class="table-responsive">
        <table class="table data-table text-center">
            <thead>
                <tr>
                    <th class="text-start">Полномочия</th>
                    <th>L1</th>
                    <th>L2</th>
                    <th>L3</th>
                    <th>L4</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="text-start small">Доступ в общественные зоны и гостевой портал</td>
                    <td><i class="bi bi-check-lg text-success"></i></td>
                    <td><i class="bi bi-check-lg text-success"></i></td>
                    <td><i class="bi bi-check-lg text-success"></i></td>
                    <td><i class="bi bi-check-lg text-success"></i></td>
                </tr>
                <tr>
                    <td class="text-start small">Доступ в рабочие помещения и корпоративные ресурсы</td>
                    <td><i class="bi bi-dash text-muted"></i></td>
                    <td><i class="bi bi-check-lg text-success"></i></td>
                    <td><i class="bi bi-check-lg text-success"></i></td>
                    <td><i class="bi bi-check-lg text-success"></i></td>
                </tr>
                <tr>
                    <td class="text-start small">Работа в веб-панели: проверка карт, журнал событий, экспорт CSV</td>
                    <td><i class="bi bi-dash text-muted"></i></td>
                    <td><i class="bi bi-dash text-muted"></i></td>
                    <td><i class="bi bi-check-lg text-success"></i></td>
                    <td><i class="bi bi-check-lg text-success"></i></td>
                </tr>
                <tr>
                    <td class="text-start small">Управление объектами и блокировка пропусков</td>
                    <td><i class="bi bi-dash text-muted"></i></td>
                    <td><i class="bi bi-dash text-muted"></i></td>
                    <td><i class="bi bi-check-lg text-success"></i></td>
                    <td><i class="bi bi-check-lg text-success"></i></td>
                </tr>
                <tr>
                    <td class="text-start small">Управление пользователями, удаление объектов, настройка уровней</td>
                    <td><i class="bi bi-dash text-muted"></i></td>
                    <td><i class="bi bi-dash text-muted"></i></td>
                    <td><i class="bi bi-dash text-muted"></i></td>
                    <td><i class="bi bi-check-lg text-success"></i></td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<?php renderLayoutEnd(); ?>
