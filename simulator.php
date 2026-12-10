<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

$user = requireAuth();
$pdo  = getDB();

$objects = $pdo->query(
    'SELECT o.*, al.level_rank AS min_level_rank, al.name AS min_level_name, al.badge_class AS min_badge_class
     FROM protected_objects o
     INNER JOIN access_levels al ON al.id = o.min_access_level_id
     ORDER BY al.level_rank ASC, o.name ASC'
)->fetchAll();

$allUsers = $pdo->query(
    'SELECT u.*, al.level_rank, al.name AS level_name, al.badge_class
     FROM users u
     INNER JOIN access_levels al ON al.id = u.access_level_id
     ORDER BY al.level_rank DESC, u.full_name ASC'
)->fetchAll();

$selectedObjectId = (int)($_GET['object_id'] ?? ($objects[0]['id'] ?? 0));
$selectedUserId   = (int)($allUsers[0]['id'] ?? $user['id']);
$checkMode        = 'user';
$manualCardUid    = '';
$checkResult      = null;
$formError        = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selectedObjectId = (int)($_POST['object_id'] ?? 0);
    $selectedUserId   = (int)($_POST['target_user_id'] ?? 0);
    $checkMode        = (string)($_POST['check_mode'] ?? 'user');
    $manualCardUid    = trim((string)($_POST['card_uid'] ?? ''));

    if (!verifyCsrf()) {
        $formError = 'Ошибка проверки токена формы. Повторите отправку.';
    } else {
        $stmtObj = $pdo->prepare(
            'SELECT o.*, al.level_rank AS min_level_rank, al.name AS min_level_name, al.badge_class AS min_badge_class
             FROM protected_objects o
             INNER JOIN access_levels al ON al.id = o.min_access_level_id
             WHERE o.id = ?
             LIMIT 1'
        );
        $stmtObj->execute([$selectedObjectId]);
        $targetObject = $stmtObj->fetch();

        if ($targetObject === false) {
            $formError = 'Выбранный объект не найден.';
        } else {
            $targetUser  = null;
            $cardUidUsed = '';

            if ($checkMode === 'card') {
                $cardUidUsed = toUpperUtf8($manualCardUid);
                if ($cardUidUsed === '') {
                    $formError = 'Введите номер электронного пропуска.';
                } else {
                    $stmtU = $pdo->prepare(
                        'SELECT u.*, al.level_rank, al.name AS level_name, al.badge_class
                         FROM users u
                         INNER JOIN access_levels al ON al.id = u.access_level_id
                         WHERE mb_lower(u.card_uid) = ?
                         LIMIT 1'
                    );
                    $stmtU->execute([toLowerUtf8($cardUidUsed)]);
                    $found = $stmtU->fetch();
                    $targetUser = $found !== false ? $found : null;
                }
            } else {
                $stmtU = $pdo->prepare(
                    'SELECT u.*, al.level_rank, al.name AS level_name, al.badge_class
                     FROM users u
                     INNER JOIN access_levels al ON al.id = u.access_level_id
                     WHERE u.id = ?
                     LIMIT 1'
                );
                $stmtU->execute([$selectedUserId]);
                $found = $stmtU->fetch();
                if ($found === false) {
                    $formError = 'Выбранный пользователь не найден.';
                } else {
                    $targetUser  = $found;
                    $cardUidUsed = (string)$found['card_uid'];
                }
            }

            if ($formError === null) {
                $result = evaluateAccess($pdo, $targetUser, $targetObject, $cardUidUsed);
                // Post/Redirect/Get: обновление страницы (F5) не дублирует запись в журнале
                $_SESSION['simulator_last'] = [
                    'result'    => $result,
                    'object_id' => $selectedObjectId,
                    'user_id'   => $selectedUserId,
                    'mode'      => $checkMode,
                    'card_uid'  => $manualCardUid,
                ];
                redirect('simulator.php');
            }
        }
    }
} elseif (isset($_SESSION['simulator_last'])) {
    $last = $_SESSION['simulator_last'];
    unset($_SESSION['simulator_last']);
    $checkResult      = $last['result'] ?? null;
    if (!isset($_GET['object_id'])) {
        $selectedObjectId = (int)($last['object_id'] ?? $selectedObjectId);
    }
    $selectedUserId   = (int)($last['user_id'] ?? $selectedUserId);
    $checkMode        = (string)($last['mode'] ?? 'user');
    $manualCardUid    = (string)($last['card_uid'] ?? '');
}

$recentChecks = $pdo->query(
    'SELECT l.*, u.full_name, o.name AS object_name
     FROM access_logs l
     LEFT JOIN users u ON u.id = l.user_id
     LEFT JOIN protected_objects o ON o.id = l.object_id
     ORDER BY l.created_at DESC, l.id DESC
     LIMIT 6'
)->fetchAll();

renderLayoutStart('Проверка доступа', 'simulator', $user);
?>

<div class="row g-4 mb-4">
    <!-- Форма симулятора -->
    <div class="col-lg-5">
        <div class="box h-100">
            <div class="box-header">
                <h2 class="box-title">Параметры проверки</h2>
            </div>
            <div class="box-body">
                <?php if ($formError !== null): ?>
                    <div class="alert alert-danger py-2 px-3 small"><?= e($formError) ?></div>
                <?php endif; ?>

                <form method="post" action="simulator.php">
                    <?= csrfField() ?>

                    <div class="mb-3">
                        <label for="objectSelect" class="form-label small fw-semibold mb-1">Целевой объект</label>
                        <select class="form-select form-select-sm" id="objectSelect" name="object_id" required>
                            <?php foreach ($objects as $obj): ?>
                                <?php
                                $prefix = $obj['object_type'] === 'zone' ? 'Зона' : 'Ресурс';
                                $closed = (int)$obj['is_active'] === 0 ? ' [закрыт]' : '';
                                ?>
                                <option value="<?= (int)$obj['id'] ?>" <?= $selectedObjectId === (int)$obj['id'] ? 'selected' : '' ?>>
                                    <?= e("[{$prefix}] {$obj['name']} (L{$obj['min_level_rank']}){$closed}") ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold d-block mb-1">Способ идентификации</label>
                        <div class="btn-group btn-group-sm w-100" role="group">
                            <input type="radio" class="btn-check" name="check_mode" id="modeUser" value="user"
                                   <?= $checkMode !== 'card' ? 'checked' : '' ?>>
                            <label class="btn btn-outline-secondary" for="modeUser">Из списка сотрудников</label>

                            <input type="radio" class="btn-check" name="check_mode" id="modeCard" value="card"
                                   <?= $checkMode === 'card' ? 'checked' : '' ?>>
                            <label class="btn btn-outline-secondary" for="modeCard">По номеру карты</label>
                        </div>
                    </div>

                    <div class="mb-4" id="userSelectWrap">
                        <label for="targetUserSelect" class="form-label small fw-semibold mb-1">Сотрудник</label>
                        <select class="form-select form-select-sm" id="targetUserSelect" name="target_user_id">
                            <?php foreach ($allUsers as $u): ?>
                                <?php $blockedTag = (int)$u['is_active'] === 0 ? ' [заблокирован]' : ''; ?>
                                <option value="<?= (int)$u['id'] ?>" <?= $selectedUserId === (int)$u['id'] ? 'selected' : '' ?>>
                                    <?= e("{$u['full_name']} - {$u['card_uid']} (L{$u['level_rank']}){$blockedTag}") ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-4 d-none" id="cardInputWrap">
                        <label for="cardUidInput" class="form-label small fw-semibold mb-1">Номер пропуска (UID)</label>
                        <input type="text" class="form-control form-control-sm mono" id="cardUidInput" name="card_uid"
                               value="<?= e($manualCardUid) ?>" placeholder="Введите номер карты">
                    </div>

                    <button type="submit" class="btn btn-dark btn-sm w-100 py-2" <?= empty($objects) ? 'disabled' : '' ?>>
                        Проверить доступ
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Результат проверки -->
    <div class="col-lg-7">
        <div class="box h-100">
            <div class="box-header">
                <h2 class="box-title">Результат проверки</h2>
                <?php if ($checkResult !== null): ?>
                    <span class="mono small text-muted">Запись #<?= (int)$checkResult['log_id'] ?></span>
                <?php endif; ?>
            </div>
            <div class="box-body">
                <?php if ($checkResult !== null): ?>
                    <?php $isGranted = $checkResult['decision'] === 'GRANTED'; ?>
                    <div class="verdict-card <?= $isGranted ? 'verdict-ok' : 'verdict-deny' ?> mb-3">
                        <div class="verdict-top">
                            <div class="verdict-icon">
                                <i class="bi <?= $isGranted ? 'bi-check-lg' : 'bi-x-lg' ?>"></i>
                            </div>
                            <div class="min-w-0">
                                <div class="verdict-heading">
                                    <?= $isGranted ? 'ДОСТУП РАЗРЕШЕН' : 'ДОСТУП ЗАПРЕЩЕН' ?>
                                </div>
                                <div class="verdict-reason"><?= e($checkResult['reason']) ?></div>
                            </div>
                        </div>
                        <div class="verdict-meta">
                            <div>
                                <div class="verdict-meta-label">Пропуск</div>
                                <div class="verdict-meta-value mono"><?= e($checkResult['card_uid']) ?></div>
                            </div>
                            <div>
                                <div class="verdict-meta-label">Объект</div>
                                <div class="verdict-meta-value" title="<?= e($checkResult['object']['name']) ?>">
                                    <?= e($checkResult['object']['name']) ?>
                                </div>
                            </div>
                            <div>
                                <div class="verdict-meta-label">Время</div>
                                <div class="verdict-meta-value mono"><?= e(formatDateTime($checkResult['timestamp'])) ?></div>
                            </div>
                        </div>
                    </div>

                    <div class="check-steps">
                        <?php foreach ($checkResult['steps'] as $step): ?>
                            <?php
                            if ($step['passed'] === true) {
                                $stepClass = 'step-ok';
                                $icon = 'bi-check-lg';
                            } elseif ($step['passed'] === false) {
                                $stepClass = 'step-fail';
                                $icon = 'bi-x-lg';
                            } else {
                                $stepClass = 'step-skip';
                                $icon = 'bi-dash';
                            }
                            ?>
                            <div class="check-step <?= $stepClass ?>">
                                <div class="step-mark"><i class="bi <?= $icon ?>"></i></div>
                                <div class="step-body">
                                    <div class="step-title"><?= e($step['title']) ?></div>
                                    <div class="step-detail"><?= e($step['detail']) ?></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="small text-muted mb-0">
                        Выберите объект и сотрудника (или номер карты) для проверки доступа.
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Последние проверки -->
<div class="box">
    <div class="box-header">
        <h2 class="box-title">Последние проверки</h2>
        <a href="logs.php" class="btn btn-sm btn-outline-secondary">Весь журнал</a>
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
                </tr>
            </thead>
            <tbody>
                <?php if (empty($recentChecks)): ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4">Записей пока нет.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($recentChecks as $row): ?>
                        <tr>
                            <td class="mono small text-muted col-compact">#<?= (int)$row['id'] ?></td>
                            <td class="col-compact"><?= renderCompactDateTime($row['created_at'], true) ?></td>
                            <td>
                                <div class="small fw-medium"><?= e(resolveLogUserName($row)) ?></div>
                                <div class="mono text-muted" style="font-size:0.74rem;"><?= e($row['card_uid_used']) ?></div>
                            </td>
                            <td class="small"><?= e($row['object_name'] ?? 'Удаленный объект') ?></td>
                            <td class="text-center col-compact"><?= renderDecisionBadge((string)$row['decision']) ?></td>
                            <td class="small text-muted"><?= e($row['reason']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php renderLayoutEnd(); ?>
