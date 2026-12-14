<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

function login_destination(): string {
    // Open the first process assigned to this user, not the default Cut & Crimp page.
    $allowed = accessible_processes();
    $processKey = $allowed ? (string) array_key_first($allowed) : '';

    if ($processKey !== '') {
        return ratUrl('ModelData.php?process=' . rawurlencode($processKey));
    }

    return ratUrl('production.php');
}

if (current_user()) {
    header('Location: ' . login_destination());
    exit;
}

$error = '';

try {
    $count = (int) db()->query('SELECT COUNT(*) FROM dbo.users')->fetchColumn();

    if ($count === 0) {
        header('Location: setup.php');
        exit;
    }
} catch (Throwable $e) {
    $error = 'Database is not ready. Open setup.php first. Details: ' . $e->getMessage();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$error) {
    verify_csrf();

    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    $stmt = db()->prepare(
        'SELECT TOP (1)
            id,
            username,
            password_hash,
            full_name,
            role,
            is_active,
            user_process
         FROM dbo.users
         WHERE username = ?'
    );
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if (
        $user
        && (int) $user['is_active'] === 1
        && password_verify($password, $user['password_hash'])
    ) {
        session_regenerate_id(true);

        $_SESSION['user'] = [
            'id' => (int) $user['id'],
            'username' => $user['username'],
            'full_name' => $user['full_name'],
            'role' => $user['role'],
            'user_process' => (string) ($user['user_process'] ?? ''),
        ];

        audit_log('LOGIN', 'user', (int) $user['id'], 'Successful login');

        header('Location: ' . login_destination());
        exit;
    }

    $error = 'Invalid username or password, or the account is inactive.';
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login · Production Data Explorer</title>
    <link rel="stylesheet" href="assets/style.css">
    <link rel="stylesheet" href="assets/csv.css">
    <link rel="stylesheet" href="assets/admin.css">
</head>
<body class="auth-body">
    <main class="auth-card">
        <div class="auth-logo">P</div>
        <div class="eyebrow">PRODUCTION DATA EXPLORER</div>
        <h1>Sign in</h1>
        <p>Sign in to manage process CSV sources and view the change history.</p>

        <?php if ($error): ?>
            <div class="notice notice-error">
                <strong>Unable to sign in</strong>
                <span><?= h($error) ?></span>
            </div>
        <?php endif; ?>

        <form method="post" class="auth-form">
            <?= csrf_field() ?>

            <label class="field">
                <span>ID Number</span>
                <input name="username" autocomplete="username" required autofocus>
            </label>

            <label class="field">
                <span>Password</span>
                <input type="password" name="password" autocomplete="current-password" required>
            </label>

            <button class="btn btn-primary" type="submit">Sign in</button>
        </form>
    </main>
</body>
</html>
