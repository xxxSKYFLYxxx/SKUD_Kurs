<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$existingUser = currentUser();
if ($existingUser !== null) {
    if ((int)$existingUser['is_active'] === 1 && (int)$existingUser['level_rank'] >= PANEL_MIN_RANK) {
        redirect('index.php');
    }
    logoutUser();
}

// Гарантируем первичную инициализацию БД до входа
getDB();

$error = null;
$loginValue = '';
$flash = getFlash();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $loginValue = trim((string)($_POST['login'] ?? ''));
    $password   = (string)($_POST['password'] ?? '');

    if (!verifyCsrf()) {
        $error = 'Истек токен формы. Обновите страницу и повторите попытку.';
    } else {
        $result = attemptLogin($loginValue, $password);
        if ($result['ok']) {
            redirect('index.php');
        }
        $error = $result['error'];
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Вход - Система электронного доступа</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body class="login-body">

<div class="login-card">
    <div class="d-flex align-items-center gap-2 mb-4 pb-3 border-bottom">
        <i class="bi bi-shield-lock fs-4 text-dark"></i>
        <div>
            <h1 class="login-title">Система электронного доступа</h1>
            <div class="small text-muted">Авторизация</div>
        </div>
    </div>

    <?php if ($flash !== null): ?>
        <div class="alert alert-<?= e($flash['type']) ?> py-2 px-3 small mb-3">
            <?= e($flash['message']) ?>
        </div>
    <?php endif; ?>

    <?php if ($error !== null): ?>
        <div class="alert alert-danger py-2 px-3 small mb-3">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <form method="post" action="login.php">
        <?= csrfField() ?>
        <div class="mb-3">
            <label for="loginInput" class="form-label small fw-semibold mb-1">Логин</label>
            <input type="text" class="form-control" id="loginInput" name="login"
                   value="<?= e($loginValue) ?>" required autofocus>
        </div>

        <div class="mb-4">
            <label for="passwordInput" class="form-label small fw-semibold mb-1">Пароль</label>
            <input type="password" class="form-control" id="passwordInput" name="password" required>
        </div>

        <button type="submit" class="btn btn-dark w-100 py-2">Войти</button>
    </form>
</div>

</body>
</html>
