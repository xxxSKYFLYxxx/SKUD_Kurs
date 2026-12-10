<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

$user = requireAuth();
$pdo  = getDB();

$filterDecision = (string)($_GET['decision'] ?? '');
$filterObjectId = (int)($_GET['object_id'] ?? 0);
$filterUserId   = (int)($_GET['user_id'] ?? 0);
$filterDateFrom = trim((string)($_GET['date_from'] ?? ''));
$filterDateTo   = trim((string)($_GET['date_to'] ?? ''));
$filterSearch   = trim((string)($_GET['q'] ?? ''));

if ($filterDateFrom !== '' && !isValidDateYmd($filterDateFrom)) {
    $filterDateFrom = '';
}
if ($filterDateTo !== '' && !isValidDateYmd($filterDateTo)) {
    $filterDateTo = '';
}

$where  = [];
$params = [];

if ($filterUserId > 0) {
    $where[]  = 'l.user_id = ?';
    $params[] = $filterUserId;
}

if (in_array($filterDecision, ['GRANTED', 'DENIED'], true)) {
    $where[]  = 'l.decision = ?';
    $params[] = $filterDecision;
}

if ($filterObjectId > 0) {
    $where[]  = 'l.object_id = ?';
    $params[] = $filterObjectId;
}

if ($filterDateFrom !== '') {
    $where[]  = 'date(l.created_at) >= ?';
    $params[] = $filterDateFrom;
}

if ($filterDateTo !== '') {
    $where[]  = 'date(l.created_at) <= ?';
    $params[] = $filterDateTo;
}

if ($filterSearch !== '') {
    $where[]  = "(mb_lower(l.card_uid_used) LIKE ? OR mb_lower(l.reason) LIKE ? OR mb_lower(COALESCE(u.full_name, '')) LIKE ? OR mb_lower(COALESCE(o.name, '')) LIKE ?)";
    $like     = '%' . toLowerUtf8($filterSearch) . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

// Экспорт в CSV
if (($_GET['export'] ?? '') === 'csv') {
    $stmtCsv = $pdo->prepare(
        "SELECT l.id, l.created_at, u.full_name, l.card_uid_used,
                o.name AS object_name, l.decision, l.reason, l.ip_address
         FROM access_logs l
         LEFT JOIN users u ON u.id = l.user_id
         LEFT JOIN protected_objects o ON o.id = l.object_id
         {$whereSql}
         ORDER BY l.created_at DESC, l.id DESC"
    );
    $stmtCsv->execute($params);
    $rows = $stmtCsv->fetchAll();

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="access_logs_' . date('Y-m-d_His') . '.csv"');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['ID', 'Дата и время', 'Сотрудник', 'Номер пропуска', 'Объект', 'Решение', 'Причина', 'IP-адрес'], ';');
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['id'],
            $r['created_at'],
            sanitizeCsvCell(resolveLogUserName($r)),
            sanitizeCsvCell($r['card_uid_used']),
            sanitizeCsvCell($r['object_name'] ?? 'Удаленный объект'),
            $r['decision'] === 'GRANTED' ? 'РАЗРЕШЕН' : 'ЗАПРЕЩЕН',
            sanitizeCsvCell($r['reason']),
            sanitizeCsvCell($r['ip_address'] ?? ''),
        ], ';');
    }
    fclose($out);
    exit;
}

$perPage = 15;
$page    = max(1, (int)($_GET['page'] ?? 1));

$stmtCount = $pdo->prepare(
    "SELECT COUNT(*)
     FROM access_logs l
     LEFT JOIN users u ON u.id = l.user_id
     LEFT JOIN protected_objects o ON o.id = l.object_id
     {$whereSql}"
);
$stmtCount->execute($params);
$totalRows  = (int)$stmtCount->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$stmtLogs = $pdo->prepare(
    "SELECT l.*, u.full_name, o.name AS object_name, o.object_type
     FROM access_logs l
     LEFT JOIN users u ON u.id = l.user_id
     LEFT JOIN protected_objects o ON o.id = l.object_id
     {$whereSql}
     ORDER BY l.created_at DESC, l.id DESC
     LIMIT ? OFFSET ?"
);
$execParams = array_merge($params, [$perPage, $offset]);
$stmtLogs->execute($execParams);
$logs = $stmtLogs->fetchAll();

$objectsList = $pdo->query('SELECT id, name FROM protected_objects ORDER BY name ASC')->fetchAll();
$usersList   = $pdo->query('SELECT id, full_name, card_uid FROM users ORDER BY full_name ASC')->fetchAll();

$queryBase = $_GET;
unset($queryBase['page'], $queryBase['export']);

renderLayoutStart('Журнал событий', 'logs', $user);
?>

<!-- Фильтры -->
<div class="box mb-4">
    <div class="box-body">
        <form method="get" action="logs.php">
            <div class="row g-3">
                <div class="col-sm-6 col-lg-2">
                    <label class="form-label small fw-semibold mb-1">Решение</label>
                    <select name="decision" class="form-select form-select-sm">
                        <option value="">Все</option>
                        <option value="GRANTED" <?= $filterDecision === 'GRANTED' ? 'selected' : '' ?>>Разрешен</option>
                        <option value="DENIED"  <?= $filterDecision === 'DENIED'  ? 'selected' : '' ?>>Запрещен</option>
                    </select>
                </div>

                <div class="col-sm-6 col-lg-3">
                    <label class="form-label small fw-semibold mb-1">Объект</label>
                    <select name="object_id" class="form-select form-select-sm">
                        <option value="0">Все объекты</option>
                        <?php foreach ($objectsList as $o): ?>
                            <option value="<?= (int)$o['id'] ?>" <?= $filterObjectId === (int)$o['id'] ? 'selected' : '' ?>>
                                <?= e($o['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-sm-6 col-lg-3">
                    <label class="form-label small fw-semibold mb-1">Пользователь</label>
                    <select name="user_id" class="form-select form-select-sm">
                        <option value="0">Все сотрудники</option>
                        <?php foreach ($usersList as $u): ?>
                            <option value="<?= (int)$u['id'] ?>" <?= $filterUserId === (int)$u['id'] ? 'selected' : '' ?>>
                                <?= e($u['full_name']) ?> (<?= e($u['card_uid']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-sm-6 col-lg-4">
                    <label class="form-label small fw-semibold mb-1">Поиск</label>
                    <input type="text" name="q" class="form-control form-control-sm"
                           value="<?= e($filterSearch) ?>" placeholder="Карта, ФИО, объект, причина">
                </div>

                <div class="col-6 col-sm-4 col-lg-2">
                    <label class="form-label small fw-semibold mb-1">Дата с</label>
                    <input type="date" name="date_from" class="form-control form-control-sm" value="<?= e($filterDateFrom) ?>">
                </div>

                <div class="col-6 col-sm-4 col-lg-2">
                    <label class="form-label small fw-semibold mb-1">Дата по</label>
                    <input type="date" name="date_to" class="form-control form-control-sm" value="<?= e($filterDateTo) ?>">
                </div>
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn btn-dark btn-sm px-3">Применить</button>
                <a href="logs.php" class="btn btn-outline-secondary btn-sm px-3">Сброс</a>
                <a href="logs.php?<?= e(http_build_query(array_merge($queryBase, ['export' => 'csv']))) ?>"
                   class="btn btn-outline-secondary btn-sm px-3 ms-auto">Экспорт CSV</a>
            </div>
        </form>
    </div>
</div>

<!-- Таблица журнала -->
<div class="box">
    <div class="box-header">
        <h2 class="box-title">Записи: <?= $totalRows ?></h2>
        <span class="small text-muted">Страница <?= $page ?> из <?= $totalPages ?></span>
    </div>

    <div class="table-responsive">
        <table class="table data-table">
            <thead>
                <tr>
                    <th class="col-compact">#</th>
                    <th class="col-compact">Время</th>
                    <th>Сотрудник</th>
                    <th>Объект</th>
                    <th class="text-center col-compact">Решение</th>
                    <th>Причина</th>
                    <th class="col-compact">IP</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">Записей не найдено.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td class="mono small text-muted col-compact">#<?= (int)$log['id'] ?></td>
                            <td class="col-compact"><?= renderCompactDateTime($log['created_at'], true) ?></td>
                            <td>
                                <div class="small fw-medium"><?= e(resolveLogUserName($log)) ?></div>
                                <div class="mono text-muted" style="font-size:0.74rem;"><?= e($log['card_uid_used']) ?></div>
                            </td>
                            <td>
                                <div class="small fw-medium"><?= e($log['object_name'] ?? 'Удаленный объект') ?></div>
                                <?php if (!empty($log['object_type'])): ?>
                                    <div class="mt-1"><?= renderObjectTypeBadge((string)$log['object_type']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-center col-compact"><?= renderDecisionBadge((string)$log['decision']) ?></td>
                            <td class="small text-muted"><?= e($log['reason']) ?></td>
                            <td class="mono small text-muted col-compact"><?= e($log['ip_address'] ?? '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
        <div class="p-3 border-top d-flex justify-content-center">
            <nav aria-label="Страницы журнала">
                <ul class="pagination pagination-sm mb-0">
                    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                        <?php $url = 'logs.php?' . http_build_query(array_merge($queryBase, ['page' => $p])); ?>
                        <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                            <a class="page-link" href="<?= e($url) ?>"><?= $p ?></a>
                        </li>
                    <?php endfor; ?>
                </ul>
            </nav>
        </div>
    <?php endif; ?>
</div>

<?php renderLayoutEnd(); ?>
