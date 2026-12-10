<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

$user = requireAuth();
$pdo  = getDB();

$stats = $pdo->query(
    "SELECT
        COUNT(*) AS total_logs,
        SUM(CASE WHEN decision = 'GRANTED' THEN 1 ELSE 0 END) AS granted_logs,
        SUM(CASE WHEN decision = 'DENIED'  THEN 1 ELSE 0 END) AS denied_logs
     FROM access_logs"
)->fetch();

$totalLogs   = (int)($stats['total_logs'] ?? 0);
$grantedLogs = (int)($stats['granted_logs'] ?? 0);
$deniedLogs  = (int)($stats['denied_logs'] ?? 0);
$grantRate   = $totalLogs > 0 ? round(($grantedLogs / $totalLogs) * 100) : 0;

$recentLogs = $pdo->query(
    'SELECT l.*, u.full_name, o.name AS object_name
     FROM access_logs l
     LEFT JOIN users u ON u.id = l.user_id
     LEFT JOIN protected_objects o ON o.id = l.object_id
     ORDER BY l.created_at DESC, l.id DESC
     LIMIT 8'
)->fetchAll();

$objects = $pdo->query(
    'SELECT o.*, al.level_rank AS min_level_rank, al.name AS min_level_name, al.badge_class AS min_badge_class
     FROM protected_objects o
     INNER JOIN access_levels al ON al.id = o.min_access_level_id
     ORDER BY al.level_rank ASC, o.name ASC'
)->fetchAll();

$activeObjectsCount = 0;
foreach ($objects as $obj) {
    if ((int)$obj['is_active'] === 1) {
        $activeObjectsCount++;
    }
}

$activeUsersCount = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE is_active = 1')->fetchColumn();
$totalUsersCount  = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();

renderLayoutStart('Обзор', 'dashboard', $user);
?>

<!-- Сводка показателей -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-label">Всего проверок</div>
            <div class="stat-value"><?= $totalLogs ?></div>
            <div class="stat-note">Записей в журнале</div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-label">Доступ разрешен</div>
            <div class="stat-value text-success"><?= $grantedLogs ?></div>
            <div class="stat-note"><?= $grantRate ?>% от общего числа</div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-label">Доступ запрещен</div>
            <div class="stat-value text-danger"><?= $deniedLogs ?></div>
            <div class="stat-note">Отклоненные попытки</div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <div class="stat-label">Активных пропусков</div>
            <div class="stat-value"><?= $activeUsersCount ?> <span class="fs-6 text-muted fw-normal">/ <?= $totalUsersCount ?></span></div>
            <div class="stat-note">Открытых объектов: <?= $activeObjectsCount ?> из <?= count($objects) ?></div>
        </div>
    </div>
</div>

<!-- Последние события и реестр объектов -->
<div class="row g-4">
    <div class="col-xl-7">
        <div class="box h-100">
            <div class="box-header">
                <h2 class="box-title">Последние события</h2>
                <a href="logs.php" class="btn btn-sm btn-outline-secondary">Весь журнал</a>
            </div>
            <div class="table-responsive">
                <table class="table data-table data-table-compact">
                    <thead>
                        <tr>
                            <th class="col-compact">Время</th>
                            <th>Сотрудник</th>
                            <th>Объект</th>
                            <th class="text-center col-compact">Решение</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recentLogs)): ?>
                            <tr>
                                <td colspan="4" class="text-center text-muted py-4">Событий пока нет.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($recentLogs as $log): ?>
                                <tr>
                                    <td class="col-compact">
                                        <?= renderCompactDateTime($log['created_at'], true) ?>
                                    </td>
                                    <td>
                                        <div class="fw-medium small"><?= e(resolveLogUserName($log)) ?></div>
                                        <div class="mono text-muted" style="font-size:0.74rem;"><?= e($log['card_uid_used']) ?></div>
                                    </td>
                                    <td>
                                        <div class="small fw-medium"><?= e($log['object_name'] ?? 'Удаленный объект') ?></div>
                                        <div class="text-muted" style="font-size:0.75rem;"><?= e($log['reason']) ?></div>
                                    </td>
                                    <td class="text-center col-compact">
                                        <?= renderDecisionBadge((string)$log['decision']) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-xl-5">
        <div class="box h-100">
            <div class="box-header">
                <h2 class="box-title">Контролируемые объекты</h2>
                <a href="objects.php" class="btn btn-sm btn-outline-secondary">Все объекты</a>
            </div>
            <div class="table-responsive">
                <table class="table data-table data-table-compact">
                    <thead>
                        <tr>
                            <th>Объект</th>
                            <th class="col-compact">Допуск</th>
                            <th class="text-center col-compact">Статус</th>
                            <th class="text-end col-icon-btn"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($objects as $obj): ?>
                            <tr>
                                <td>
                                    <div class="small fw-medium"><?= e($obj['name']) ?></div>
                                    <div class="text-muted" style="font-size:0.74rem;"><?= e($obj['location']) ?></div>
                                </td>
                                <td class="col-compact">
                                    <?= renderLevelBadge((int)$obj['min_level_rank'], (string)$obj['min_level_name'], (string)$obj['min_badge_class']) ?>
                                </td>
                                <td class="text-center col-compact">
                                    <?= renderActiveBadge((int)$obj['is_active'], 'Работает', 'Закрыт') ?>
                                </td>
                                <td class="text-end col-icon-btn">
                                    <a href="simulator.php?object_id=<?= (int)$obj['id'] ?>"
                                       class="btn btn-sm btn-outline-secondary py-0 px-2"
                                       title="Проверить пропуск на объекте">
                                        <i class="bi bi-arrow-right"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php renderLayoutEnd(); ?>
