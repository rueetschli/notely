<?php

declare(strict_types=1);

require_once __DIR__ . '/utils.php';

if (app_get_current_session() !== null) {
    header('Location: index.php');
    exit;
}

$error = '';
$selectedSchool = $_POST['school'] ?? 'KSSO';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $school = strtoupper(trim($_POST['school'] ?? ''));

    if ($username === '' || $password === '') {
        $error = 'Bitte Benutzername und Passwort ausfüllen.';
    } elseif (!isset(SCHOOL_OPTIONS[$school])) {
        $error = 'Bitte eine Schule auswählen.';
    } else {
        try {
            $auth = kaschuso_authorize($school, $username, $password);
            create_session($username, $school, $auth['access_token'], $password);
            header('Location: index.php');
            exit;
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();
        } catch (Throwable $exception) {
            $error = 'Die Anmeldung ist fehlgeschlagen: ' . $exception->getMessage();
        }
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
        <h1>Kaschuso Anmeldung</h1>
        <p class="intro">Melde dich mit deinen Kaschuso-Zugangsdaten an. Die Daten werden verschlüsselt gespeichert, um dich angemeldet zu lassen.</p>
        <?php if ($error !== ''): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <form method="post" class="form-grid">
            <label>
                <span>Schule</span>
                <select name="school" required>
                    <?php foreach (SCHOOL_OPTIONS as $code => $label): ?>
                        <option value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>" <?= $code === strtoupper($selectedSchool) ? 'selected' : '' ?>><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                <span>Benutzername</span>
                <input type="text" name="username" autocomplete="username" required value="<?= isset($_POST['username']) ? htmlspecialchars($_POST['username'], ENT_QUOTES, 'UTF-8') : '' ?>">
            </label>
            <label>
                <span>Passwort</span>
                <input type="password" name="password" autocomplete="current-password" required>
            </label>
            <button type="submit" class="primary">Anmelden</button>
        </form>
        <p class="hint">Falls du dich zum ersten Mal anmeldest, öffne zuerst schulnetz-mobile und versuche es anschließend erneut.</p>
    </main>
</body>
</html>
