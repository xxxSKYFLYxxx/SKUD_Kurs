<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

$user = requireAuth();
$pdo  = getDB();
$rank = (int)$user['level_rank'];
$canManage = $rank >= 3;
$canDelete = $rank >= 4;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf()) {
        setFlash('danger', 'Ошибка проверки токена формы.');
        redirect('objects.php');
    }

    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create' || $action === 'update') {
        $id          = (int)($_POST['id'] ?? 0);
        $name        = trim((string)($_POST['name'] ?? ''));
        $objectType  = (string)($_POST['object_type'] ?? 'zone');
        $location    = trim((string)($_POST['location'] ?? ''));
        $minLevelId  = (int)($_POST['min_access_level_id'] ?? 0);
        $description = trim((string)($_POST['description'] ?? ''));
        $isActive    = isset($_POST['is_active']) ? 1 : 0;

        if ($name === '' || $location === '' || !in_array($objectType, ['zone', 'resource'], true) || !accessLevelExists($pdo, $minLevelId)) {
            setFlash('danger', 'Заполните обязательные поля объекта корректно.');
            redirect($action === 'update' ? "objects.php?edit={$id}" : 'objects.php');
        }

        if ($action === 'create') {
            $stmt = $pdo->prepare(
                'INSERT INTO protected_objects (name, object_type, location, min_access_level_id, description, is_active)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$name, $objectType, $location, $minLevelId, $description, $isActive]);
            setFlash('success', "Объект «{$name}» добавлен.");
        } else {
            $stmt = $pdo->prepare(
                'UPDATE protected_objects
                 SET name = ?, object_type = ?, location = ?, min_access_level_id = ?, description = ?, is_active = ?
                 WHERE id = ?'
            );
            $stmt->execute([$name, $objectType, $location, $minLevelId, $description, $isActive, $id]);
            if ($stmt->rowCount() === 0) {
                setFlash('danger', 'Объект не найден.');
            } else {
                setFlash('success', "Объект «{$name}» обновлен.");
            }
        }
        redirect('objects.php');
    }

    if ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('UPDATE protected_objects SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END WHERE id = ?');
        $stmt->execute([$id]);
        if ($stmt->rowCount() === 0) {
            setFlash('danger', 'Объект не найден.');
        } else {
            setFlash('info', 'Статус объекта изменен.');
        }
        redirect('objects.php');
    }

    if ($action === 'delete') {
        if (!$canDelete) {
            setFlash('danger', 'Недостаточно прав для удаления объектов.');
            redirect('objects.php');
        }
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('DELETE FROM protected_objects WHERE id = ?');
        $stmt->execute([$id]);
        if ($stmt->rowCount() === 0) {
            setFlash('danger', 'Объект не найден.');
        } else {
            setFlash('warning', 'Объект удален. Записи в журнале сохранены.');
        }
        redirect('objects.php');
    }
}

$typeFilter  = (string)($_GET['type'] ?? '');
$levelFilter = (int)($_GET['level_id'] ?? 0);
$searchQuery = trim((string)($_GET['q'] ?? ''));

$where  = [];
$params = [];

if (in_array($typeFilter, ['zone', 'resource'], true)) {
    $where[]  = 'o.object_type = ?';
    $params[] = $typeFilter;
}
if ($levelFilter > 0) {
    $where[]  = 'o.min_access_level_id = ?';
    $params[] = $levelFilter;
}
if ($searchQuery !== '') {
    $where[]  = "(mb_lower(o.name) LIKE ? OR mb_lower(o.location) LIKE ? OR mb_lower(COALESCE(o.description, '')) LIKE ?)";
    $like     = '%' . toLowerUtf8($searchQuery) . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$stmtObjects = $pdo->prepare(
    "SELECT o.*, al.level_rank AS min_level_rank, al.name AS min_level_name, al.badge_class AS min_badge_class
     FROM protected_objects o
     INNER JOIN access_levels al ON al.id = o.min_access_level_id
     {$whereSql}
     ORDER BY al.level_rank ASC, o.name ASC"
);
$stmtObjects->execute($params);
$objects = $stmtObjects->fetchAll();

$levels = fetchAllLevels($pdo);

$editObject = null;
if ($canManage && isset($_GET['edit'])) {
    $stmtEdit = $pdo->prepare('SELECT * FROM protected_objects WHERE id = ? LIMIT 1');
    $stmtEdit->execute([(int)$_GET['edit']]);
    $row = $stmtEdit->fetch();
    $editObject = $row !== false ? $row : null;
}

renderLayoutStart('Объекты и зоны', 'objects', $user);
?>

<?php if ($editObject !== null): ?>
    <div class="box mb-4">
        <div class="box-header">
            <h2 class="box-title">Редактирование: <?= e($editObject['name']) ?></h2>
            <a href="objects.php" class="btn btn-sm btn-outline-secondary">Отмена</a>
        </div>
        <div class="box-body">
            <form method="post" action="objects.php" class="row g-3">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" value="<?= (int)$editObject['id'] ?>">

                <div class="col-md-5">
                    <label class="form-label small fw-semibold mb-1">Название</label>
                    <input type="text" name="name" class="form-control form-control-sm" value="<?= e($editObject['name']) ?>" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1">Тип</label>
                    <select name="object_type" class="form-select form-select-sm">
                        <option value="zone" <?= $editObject['object_type'] === 'zone' ? 'selected' : '' ?>>Физическая зона</option>
                        <option value="resource" <?= $editObject['object_type'] === 'resource' ? 'selected' : '' ?>>Цифровой ресурс</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold mb-1">Мин. уровень допуска</label>
                    <select name="min_access_level_id" class="form-select form-select-sm" required>
                        <?php foreach ($levels as $lvl): ?>
                            <option value="<?= (int)$lvl['id'] ?>" <?= (int)$editObject['min_access_level_id'] === (int)$lvl['id'] ? 'selected' : '' ?>>
                                L<?= (int)$lvl['level_rank'] ?> · <?= e($lvl['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-5">
                    <label class="form-label small fw-semibold mb-1">Расположение / Сеть</label>
                    <input type="text" name="location" class="form-control form-control-sm" value="<?= e($editObject['location']) ?>" required>
                </div>
                <div class="col-md-7">
                    <label class="form-label small fw-semibold mb-1">Описание</label>
                    <input type="text" name="description" class="form-control form-control-sm" value="<?= e($editObject['description']) ?>">
                </div>
                <div class="col-12 d-flex justify-content-between align-items-center">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="editObjActive" name="is_active"
                               <?= (int)$editObject['is_active'] === 1 ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="editObjActive">Объект активен</label>
                    </div>
                    <button type="submit" class="btn btn-dark btn-sm">Сохранить</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<!-- Фильтры и кнопка добавления -->
<div class="box mb-4">
    <div class="box-body d-flex justify-content-between align-items-end flex-wrap gap-3">
        <form method="get" action="objects.php" class="row g-3 align-items-end flex-grow-1">
            <div class="col-sm-4 col-md-3">
                <label class="form-label small fw-semibold mb-1">Тип объекта</label>
                <select name="type" class="form-select form-select-sm">
                    <option value="">Все типы</option>
                    <option value="zone" <?= $typeFilter === 'zone' ? 'selected' : '' ?>>Физическая зона</option>
                    <option value="resource" <?= $typeFilter === 'resource' ? 'selected' : '' ?>>Цифровой ресурс</option>
                </select>
            </div>
            <div class="col-sm-4 col-md-3">
                <label class="form-label small fw-semibold mb-1">Уровень допуска</label>
                <select name="level_id" class="form-select form-select-sm">
                    <option value="0">Любой</option>
                    <?php foreach ($levels as $lvl): ?>
                        <option value="<?= (int)$lvl['id'] ?>" <?= $levelFilter === (int)$lvl['id'] ? 'selected' : '' ?>>
                            L<?= (int)$lvl['level_rank'] ?> · <?= e($lvl['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-4 col-md-3">
                <label class="form-label small fw-semibold mb-1">Поиск</label>
                <input type="text" name="q" class="form-control form-control-sm" value="<?= e($searchQuery) ?>" placeholder="Название или адрес">
            </div>
            <div class="col-auto d-flex gap-2">
                <button type="submit" class="btn btn-dark btn-sm">Найти</button>
                <a href="objects.php" class="btn btn-outline-secondary btn-sm">Сброс</a>
            </div>
        </form>

        <?php if ($canManage): ?>
            <button class="btn btn-dark btn-sm" data-bs-toggle="modal" data-bs-target="#createObjectModal">
                <i class="bi bi-plus-lg me-1"></i> Добавить объект
            </button>
        <?php endif; ?>
    </div>
</div>

<div class="box">
    <div class="table-responsive">
        <table class="table data-table">
            <thead>
                <tr>
                    <th>Объект</th>
                    <th>Тип</th>
                    <th>Расположение</th>
                    <th class="col-compact">Мин. уровень</th>
                    <th class="text-center col-compact">Статус</th>
                    <th class="text-end col-compact">Действия</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($objects)): ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4">Объекты не найдены.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($objects as $obj): ?>
                        <?php
                        $objActive = (int)$obj['is_active'] === 1;
                        ?>
                        <tr>
                            <td>
                                <div class="fw-medium"><?= e($obj['name']) ?></div>
                                <?php if (!empty($obj['description'])): ?>
                                    <div class="small text-muted"><?= e($obj['description']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= renderObjectTypeBadge((string)$obj['object_type']) ?></td>
                            <td class="small text-muted"><?= e($obj['location']) ?></td>
                            <td><?= renderLevelBadge((int)$obj['min_level_rank'], (string)$obj['min_level_name'], (string)$obj['min_badge_class']) ?></td>
                            <td class="text-center col-compact"><?= renderActiveBadge((int)$obj['is_active'], 'Работает', 'Закрыт') ?></td>
                            <td class="text-end text-nowrap">
                                <a href="simulator.php?object_id=<?= (int)$obj['id'] ?>"
                                   class="btn btn-sm btn-outline-secondary" title="Проверить доступ">
                                    <i class="bi bi-upc-scan"></i>
                                </a>

                                <?php if ($canManage): ?>
                                    <a href="objects.php?edit=<?= (int)$obj['id'] ?>"
                                       class="btn btn-sm btn-outline-secondary" title="Редактировать">
                                        <i class="bi bi-pencil"></i>
                                    </a>

                                    <form method="post" action="objects.php" class="d-inline">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="id" value="<?= (int)$obj['id'] ?>">
                                        <button type="submit"
                                                class="btn btn-sm btn-outline-secondary"
                                                title="<?= $objActive ? 'Закрыть на обслуживание' : 'Открыть объект' ?>">
                                            <i class="bi <?= $objActive ? 'bi-pause' : 'bi-play' ?>"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>

                                <?php if ($canDelete): ?>
                                    <form method="post" action="objects.php" class="d-inline">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int)$obj['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger"
                                                data-confirm="Удалить объект «<?= e($obj['name']) ?>»?"
                                                title="Удалить">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($canManage): ?>
<div class="modal fade" id="createObjectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="objects.php">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="create">
                <div class="modal-header py-2 px-3">
                    <h5 class="modal-title fs-6 fw-semibold">Новый объект</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Закрыть"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold mb-1">Название</label>
                        <input type="text" name="name" class="form-control form-control-sm" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1">Тип</label>
                            <select name="object_type" class="form-select form-select-sm">
                                <option value="zone">Физическая зона</option>
                                <option value="resource">Цифровой ресурс</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1">Мин. уровень</label>
                            <select name="min_access_level_id" class="form-select form-select-sm" required>
                                <?php foreach ($levels as $lvl): ?>
                                    <option value="<?= (int)$lvl['id'] ?>">
                                        L<?= (int)$lvl['level_rank'] ?> · <?= e($lvl['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold mb-1">Расположение / Сеть</label>
                        <input type="text" name="location" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold mb-1">Описание</label>
                        <textarea name="description" class="form-control form-control-sm" rows="2"></textarea>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="newObjActive" name="is_active" checked>
                        <label class="form-check-label small" for="newObjActive">Объект активен</label>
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
