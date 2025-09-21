<?php

declare(strict_types=1);

require_once __DIR__ . '/utils.php';

if (app_get_current_user() !== null) {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = 'Bitte Benutzername und Passwort ausfüllen.';
    } else {
        $user = authenticate($username, $password);
        if ($user !== null) {
            create_session($user['username']);
            header('Location: index.php');
            exit;
        }

        $error = 'Die Zugangsdaten sind unbekannt. Bitte erneut versuchen.';
    }
}

?><!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notely Web – Anmeldung</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="auth-page">
    <main class="auth-card">
        <h1>Willkommen zurück</h1>
        <p class="intro">Melde dich an, um deine Prüfungen, Noten und Promotionspunkte zu verwalten.</p>
        <?php if ($error !== ''): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <form method="post" class="form-grid">
            <label>
                <span>Benutzername</span>
                <input type="text" name="username" autocomplete="username" required>
            </label>
            <label>
                <span>Passwort</span>
                <input type="password" name="password" autocomplete="current-password" required>
            </label>
            <button type="submit" class="primary">Anmelden</button>
        </form>
        <p class="hint">Demo-Zugang: <strong>student</strong> / <strong>passwort123</strong></p>
    </main>
</body>
</html>
