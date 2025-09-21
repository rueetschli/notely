<?php

declare(strict_types=1);

require_once __DIR__ . '/utils.php';

$user = require_login();
$errors = [];
$flash = '';

if (isset($_GET['flash'])) {
    $flashKey = $_GET['flash'];
    $messages = [
        'exam-added' => 'Die Prüfung wurde erfolgreich gespeichert.',
        'grade-added' => 'Die Note wurde ergänzt.',
        'promotion-added' => 'Die Promotionspunkte wurden aktualisiert.',
    ];
    if (isset($messages[$flashKey])) {
        $flash = $messages[$flashKey];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    switch ($action) {
        case 'add_exam':
            $title = trim($_POST['title'] ?? '');
            $date = trim($_POST['date'] ?? '');

            if ($title === '' || $date === '') {
                $errors[] = 'Bitte mindestens Titel und Datum für die Prüfung angeben.';
                break;
            }

            add_exam($user['username'], [
                'title' => $title,
                'date' => $date,
                'time' => trim($_POST['time'] ?? ''),
                'location' => trim($_POST['location'] ?? ''),
                'description' => trim($_POST['description'] ?? ''),
            ]);

            header('Location: index.php?flash=exam-added');
            exit;

        case 'add_grade':
            $course = trim($_POST['course'] ?? '');
            $grade = trim($_POST['grade'] ?? '');
            $date = trim($_POST['date'] ?? '');

            if ($course === '' || $grade === '' || $date === '') {
                $errors[] = 'Für eine Note werden Kurs, Datum und Note benötigt.';
                break;
            }

            add_grade($user['username'], [
                'course' => $course,
                'grade' => $grade,
                'date' => $date,
                'description' => trim($_POST['description'] ?? ''),
            ]);

            header('Location: index.php?flash=grade-added');
            exit;

        case 'add_promotion':
            $title = trim($_POST['title'] ?? '');
            $points = (int) ($_POST['points'] ?? 0);

            if ($title === '' || $points === 0) {
                $errors[] = 'Bitte Titel und Punkte für den Promotionseintrag ausfüllen (Punkte ungleich 0).';
                break;
            }

            add_promotion($user['username'], [
                'title' => $title,
                'points' => $points,
                'date' => trim($_POST['date'] ?? ''),
                'description' => trim($_POST['description'] ?? ''),
            ]);

            header('Location: index.php?flash=promotion-added');
            exit;

        default:
            $errors[] = 'Die angeforderte Aktion wird nicht unterstützt.';
    }
}

$exams = get_user_exams($user['username']);
$grades = get_user_grades($user['username']);
$promotions = get_user_promotions($user['username']);
$totalPromotionPoints = calculate_promotion_points($user['username']);

$upcomingExams = array_filter($exams, static function ($exam) {
    $date = strtotime($exam['date'] ?? '');
    return $date !== false && $date >= strtotime('today');
});

?><!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notely Web – Dashboard</title>
    <link rel="stylesheet" href="assets/style.css">
    <script defer src="assets/script.js"></script>
</head>
<body>
    <header class="top-bar">
        <div class="container">
            <div class="branding">
                <span class="app-name">Notely Web</span>
                <span class="tagline">Dein persönlicher Lernbegleiter</span>
            </div>
            <div class="user-info">
                <span><?= htmlspecialchars($user['full_name'] ?? $user['username'], ENT_QUOTES, 'UTF-8') ?></span>
                <a class="button" href="logout.php">Abmelden</a>
            </div>
        </div>
    </header>

    <main class="container dashboard">
        <?php if ($flash !== ''): ?>
            <div class="alert alert-success"><?= htmlspecialchars($flash, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <?php foreach ($errors as $error): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endforeach; ?>

        <section class="grid">
            <article class="card highlight">
                <h2>Anstehende Prüfungen</h2>
                <?php if (empty($upcomingExams)): ?>
                    <p class="empty">Aktuell stehen keine Prüfungen an. Genieße die freie Zeit! 🎉</p>
                <?php else: ?>
                    <ul class="timeline">
                        <?php foreach ($upcomingExams as $exam): ?>
                            <?php
                                $date = strtotime($exam['date']);
                                $formattedDate = $date ? date('d.m.Y', $date) : htmlspecialchars($exam['date'], ENT_QUOTES, 'UTF-8');
                                $time = htmlspecialchars($exam['time'] ?? '', ENT_QUOTES, 'UTF-8');
                                $location = htmlspecialchars($exam['location'] ?? '', ENT_QUOTES, 'UTF-8');
                                $description = htmlspecialchars($exam['description'] ?? '', ENT_QUOTES, 'UTF-8');
                                $title = htmlspecialchars($exam['title'] ?? '', ENT_QUOTES, 'UTF-8');
                                $daysRemaining = null;
                                if ($date) {
                                    $daysRemaining = (int) ceil(($date - time()) / 86400);
                                }
                            ?>
                            <li data-exam-date="<?= htmlspecialchars($exam['date'], ENT_QUOTES, 'UTF-8') ?>">
                                <div class="timeline-date"><?= $formattedDate ?></div>
                                <div class="timeline-content">
                                    <h3><?= $title ?></h3>
                                    <?php if ($time !== '' || $location !== ''): ?>
                                        <p class="meta">
                                            <?php if ($time !== ''): ?><span>⏰ <?= $time ?></span><?php endif; ?>
                                            <?php if ($location !== ''): ?><span>📍 <?= $location ?></span><?php endif; ?>
                                        </p>
                                    <?php endif; ?>
                                    <?php if ($description !== ''): ?>
                                        <p><?= $description ?></p>
                                    <?php endif; ?>
                                    <?php if ($daysRemaining !== null): ?>
                                        <p class="countdown" data-countdown>
                                            <?php if ($daysRemaining > 0): ?>Noch <?= $daysRemaining ?> <?= $daysRemaining === 1 ? 'Tag' : 'Tage' ?><?php else: ?>Heute ist es soweit!<?php endif; ?>
                                        </p>
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <details class="form-details">
                    <summary>Neue Prüfung hinzufügen</summary>
                    <form method="post" class="form-grid">
                        <input type="hidden" name="action" value="add_exam">
                        <label>
                            <span>Titel *</span>
                            <input type="text" name="title" required>
                        </label>
                        <label>
                            <span>Datum *</span>
                            <input type="date" name="date" required>
                        </label>
                        <label>
                            <span>Uhrzeit</span>
                            <input type="time" name="time">
                        </label>
                        <label>
                            <span>Ort</span>
                            <input type="text" name="location" placeholder="Raum, Gebäude ...">
                        </label>
                        <label class="full">
                            <span>Beschreibung</span>
                            <textarea name="description" rows="3" placeholder="Inhalte, Lernschwerpunkte oder Hinweise"></textarea>
                        </label>
                        <button type="submit" class="primary">Prüfung speichern</button>
                    </form>
                </details>
            </article>

            <article class="card">
                <h2>Erhaltene Noten</h2>
                <?php if (empty($grades)): ?>
                    <p class="empty">Es wurden noch keine Noten erfasst.</p>
                <?php else: ?>
                    <div class="grades">
                        <?php foreach ($grades as $grade): ?>
                            <?php
                                $date = strtotime($grade['date']);
                                $formattedDate = $date ? date('d.m.Y', $date) : htmlspecialchars($grade['date'], ENT_QUOTES, 'UTF-8');
                            ?>
                            <div class="grade-item">
                                <div class="grade-score"><?= htmlspecialchars($grade['grade'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="grade-content">
                                    <h3><?= htmlspecialchars($grade['course'], ENT_QUOTES, 'UTF-8') ?></h3>
                                    <p class="meta">Erhalten am <?= $formattedDate ?></p>
                                    <?php if (($grade['description'] ?? '') !== ''): ?>
                                        <p><?= htmlspecialchars($grade['description'], ENT_QUOTES, 'UTF-8') ?></p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <details class="form-details">
                    <summary>Neue Note eintragen</summary>
                    <form method="post" class="form-grid">
                        <input type="hidden" name="action" value="add_grade">
                        <label>
                            <span>Kurs *</span>
                            <input type="text" name="course" required>
                        </label>
                        <label>
                            <span>Datum *</span>
                            <input type="date" name="date" required>
                        </label>
                        <label>
                            <span>Note *</span>
                            <input type="text" name="grade" required>
                        </label>
                        <label class="full">
                            <span>Beschreibung</span>
                            <textarea name="description" rows="3" placeholder="Feedback oder Kontext"></textarea>
                        </label>
                        <button type="submit" class="primary">Note speichern</button>
                    </form>
                </details>
            </article>

            <article class="card">
                <h2>Promotionspunkte</h2>
                <div class="promotion-total">
                    <span class="label">Gesamtpunkte</span>
                    <span class="value"><?= $totalPromotionPoints ?></span>
                </div>
                <?php if (empty($promotions)): ?>
                    <p class="empty">Noch keine Promotionspunkte gesammelt. Weiter so!</p>
                <?php else: ?>
                    <ul class="promotion-list">
                        <?php foreach ($promotions as $entry): ?>
                            <?php
                                $date = strtotime($entry['date']);
                                $formattedDate = $date ? date('d.m.Y', $date) : htmlspecialchars($entry['date'], ENT_QUOTES, 'UTF-8');
                            ?>
                            <li>
                                <div class="promotion-points">+<?= htmlspecialchars((string) $entry['points'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="promotion-details">
                                    <h3><?= htmlspecialchars($entry['title'], ENT_QUOTES, 'UTF-8') ?></h3>
                                    <p class="meta"><?= $formattedDate ?></p>
                                    <?php if (($entry['description'] ?? '') !== ''): ?>
                                        <p><?= htmlspecialchars($entry['description'], ENT_QUOTES, 'UTF-8') ?></p>
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <details class="form-details">
                    <summary>Promotion hinzufügen</summary>
                    <form method="post" class="form-grid">
                        <input type="hidden" name="action" value="add_promotion">
                        <label>
                            <span>Bezeichnung *</span>
                            <input type="text" name="title" required>
                        </label>
                        <label>
                            <span>Datum</span>
                            <input type="date" name="date">
                        </label>
                        <label>
                            <span>Punkte *</span>
                            <input type="number" name="points" step="1" required>
                        </label>
                        <label class="full">
                            <span>Beschreibung</span>
                            <textarea name="description" rows="3" placeholder="Begründung oder Hinweise"></textarea>
                        </label>
                        <button type="submit" class="primary">Eintrag speichern</button>
                    </form>
                </details>
            </article>
        </section>
    </main>

    <footer class="footer">
        <div class="container">
            <p>Notely Web &mdash; inspiriert von der ursprünglichen App und neu gedacht für den Browser.</p>
        </div>
    </footer>
</body>
</html>
