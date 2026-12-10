<?php
declare(strict_types=1);

/**
 * Единый шаблон страницы с вертикальным левым <header> на всю высоту окна (100vh).
 */
function renderLayoutStart(string $pageTitle, string $activePage, array $user): void
{
    $rank = (int)$user['level_rank'];

    $navItems = [
        ['id' => 'dashboard', 'href' => 'index.php',     'icon' => 'bi-speedometer2',  'label' => 'Обзор'],
        ['id' => 'simulator', 'href' => 'simulator.php', 'icon' => 'bi-upc-scan',      'label' => 'Проверка доступа'],
        ['id' => 'logs',      'href' => 'logs.php',      'icon' => 'bi-journal-text',  'label' => 'Журнал событий'],
        ['id' => 'objects',   'href' => 'objects.php',   'icon' => 'bi-door-closed',   'label' => 'Объекты и зоны'],
        ['id' => 'users',     'href' => 'users.php',     'icon' => 'bi-people',        'label' => 'Пользователи'],
        ['id' => 'levels',    'href' => 'levels.php',    'icon' => 'bi-layers',        'label' => 'Уровни допуска'],
    ];

    $flash = getFlash();
    ?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> - Система электронного доступа</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body class="app-body">

<!-- Верхняя полоса для мобильных экранов -->
<div class="mobile-bar d-lg-none">
    <button class="btn btn-sm btn-outline-light" type="button" id="sidebarToggle" aria-label="Меню">
        <i class="bi bi-list"></i>
    </button>
    <span class="fw-semibold text-white">СКУД · Система доступа</span>
    <span class="mono small text-light">L<?= $rank ?></span>
</div>
<div class="sidebar-backdrop d-lg-none" id="sidebarBackdrop"></div>

<div class="app-layout">
    <!-- Вертикальный <header> в левой части экрана на всю высоту окна (100vh) -->
    <header class="side-header" id="sideHeader" role="banner">
        <div class="side-brand">
            <a href="index.php" class="side-brand-link">
                <i class="bi bi-shield-lock"></i>
                <div>
                    <div class="side-brand-name">СКУД</div>
                    <div class="side-brand-sub">Электронный доступ</div>
                </div>
            </a>
        </div>

        <nav class="side-nav" aria-label="Разделы системы">
            <ul class="side-nav-list">
                <?php foreach ($navItems as $item): ?>
                    <?php $isActive = ($activePage === $item['id']); ?>
                    <li>
                        <a href="<?= e($item['href']) ?>" class="side-nav-link <?= $isActive ? 'active' : '' ?>">
                            <i class="bi <?= e($item['icon']) ?>"></i>
                            <span><?= e($item['label']) ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>

        <!-- Блок текущего пользователя и его уровня допуска -->
        <div class="side-user">
            <div class="side-user-name" title="<?= e($user['full_name']) ?>">
                <?= e($user['full_name']) ?>
            </div>
            <div class="side-user-role"><?= e($user['position']) ?></div>

            <div class="side-user-badges">
                <span class="side-card-id" title="Номер электронного пропуска"><?= e($user['card_uid']) ?></span>
                <?= renderLevelBadge($rank, (string)$user['level_name'], (string)$user['badge_class']) ?>
            </div>

            <a href="logout.php" class="btn btn-sm side-logout w-100">
                <i class="bi bi-box-arrow-left me-1"></i> Выход
            </a>
        </div>
    </header>

    <!-- Рабочая область -->
    <div class="app-main">
        <div class="page-head">
            <h1 class="page-title"><?= e($pageTitle) ?></h1>
        </div>

        <main class="page-body">
            <?php if ($flash !== null): ?>
                <?php
                $alertIcon = match ($flash['type']) {
                    'success' => 'bi-check-circle-fill',
                    'danger'  => 'bi-exclamation-circle-fill',
                    'warning' => 'bi-exclamation-triangle-fill',
                    default   => 'bi-info-circle-fill',
                };
                ?>
                <div class="alert alert-<?= e($flash['type']) ?> app-alert fade show" role="alert">
                    <div class="app-alert-text">
                        <i class="bi <?= $alertIcon ?>"></i>
                        <span><?= e($flash['message']) ?></span>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Закрыть"></button>
                </div>
            <?php endif; ?>
    <?php
}

/**
 * Окончание шаблона страницы.
 */
function renderLayoutEnd(): void
{
    ?>
        </main>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/app.js"></script>
</body>
</html>
    <?php
}
