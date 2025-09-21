<?php

declare(strict_types=1);

require_once __DIR__ . '/utils.php';

$session = require_login();

function parse_datetime_value(?string $value): ?DateTimeImmutable
{
    if ($value === null || $value === '') {
        return null;
    }

    try {
        return new DateTimeImmutable($value);
    } catch (Exception $exception) {
        return null;
    }
}

function format_date_local(?DateTimeInterface $date, string $format = 'd.m.Y'): string
{
    return $date instanceof DateTimeInterface ? $date->format($format) : '–';
}

function format_grade_mark($value): string
{
    if (!is_numeric($value)) {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    $mark = (float) $value;
    $formatted = number_format($mark, 2, '.', '');
    $formatted = rtrim(rtrim($formatted, '0'), '.');

    return $formatted;
}

function grade_color_class($value): string
{
    if (!is_numeric($value)) {
        return 'grade-badge';
    }

    $mark = (float) $value;
    if ($mark >= 4.5) {
        return 'grade-badge grade-badge--good';
    }
    if ($mark >= 4.0) {
        return 'grade-badge grade-badge--ok';
    }

    return 'grade-badge grade-badge--bad';
}

function group_grades_by_subject(array $grades): array
{
    $grouped = [];

    foreach ($grades as $grade) {
        $subject = trim((string) ($grade['subject'] ?? $grade['course'] ?? ''));
        if ($subject === '') {
            $subject = 'Unbekannt';
        }

        if (!isset($grouped[$subject])) {
            $grouped[$subject] = [
                'grades' => [],
                'average' => null,
                'average_formatted' => '–',
                'rounded_half' => null,
            ];
        }

        $grouped[$subject]['grades'][] = $grade;
    }

    foreach ($grouped as $subject => &$data) {
        $sum = 0.0;
        $weightSum = 0.0;
        foreach ($data['grades'] as $grade) {
            if (!is_numeric($grade['mark'] ?? null)) {
                continue;
            }

            $mark = (float) $grade['mark'];
            $weight = is_numeric($grade['weight'] ?? null) ? (float) $grade['weight'] : 1.0;
            if ($weight <= 0) {
                $weight = 1.0;
            }

            $sum += $mark * $weight;
            $weightSum += $weight;
        }

        if ($weightSum > 0) {
            $average = $sum / $weightSum;
            $data['average'] = $average;
            $data['average_formatted'] = number_format($average, 3, '.', '');
            $data['rounded_half'] = round($average * 2) / 2;
        }
    }
    unset($data);

    ksort($grouped, SORT_NATURAL | SORT_FLAG_CASE);

    return $grouped;
}

function compute_promotion(array $grouped): array
{
    $candidates = [];
    foreach ($grouped as $subject => $data) {
        if ($data['rounded_half'] !== null) {
            $candidates[] = [
                'subject' => $subject,
                'average' => $data['average'],
                'average_formatted' => $data['average_formatted'],
                'rounded_half' => $data['rounded_half'],
            ];
        }
    }

    usort($candidates, static function ($a, $b) {
        return ($a['average'] ?? 0) <=> ($b['average'] ?? 0);
    });

    $limit = min(5, count($candidates));
    $selected = array_slice($candidates, 0, $limit);

    $total = 0.0;
    foreach ($selected as $item) {
        $total += (float) $item['rounded_half'];
    }
    $total = round($total, 1);

    return [
        'total' => $total,
        'selected' => $selected,
    ];
}

function prepare_upcoming_exams(array $exams): array
{
    $today = new DateTimeImmutable('today');
    $threshold = $today->modify('-1 day');
    $entries = [];

    foreach ($exams as $exam) {
        $start = parse_datetime_value($exam['startDate'] ?? null);
        if ($start === null || $start < $threshold) {
            continue;
        }

        $entries[] = [
            'raw' => $exam,
            'start' => $start,
            'end' => parse_datetime_value($exam['endDate'] ?? null),
        ];
    }

    usort($entries, static function ($a, $b) {
        return ($a['start'] <=> $b['start']);
    });

    return $entries;
}

$student = null;
$grades = [];
$exams = [];
$studentError = null;
$gradesError = null;
$examsError = null;

try {
    $student = kaschuso_fetch_student($session);
    $fullName = trim(($student['firstName'] ?? '') . ' ' . ($student['lastName'] ?? ''));
    if ($fullName !== '' && ($session['student_name'] ?? '') !== $fullName) {
        $session['student_name'] = $fullName;
        update_session($session);
    }
} catch (RuntimeException $exception) {
    $studentError = 'Schülerdaten konnten nicht geladen werden: ' . $exception->getMessage();
} catch (Throwable $exception) {
    $studentError = 'Schülerdaten konnten nicht geladen werden: ' . $exception->getMessage();
}

try {
    $grades = kaschuso_fetch_grades($session);
} catch (RuntimeException $exception) {
    $gradesError = 'Noten konnten nicht geladen werden: ' . $exception->getMessage();
} catch (Throwable $exception) {
    $gradesError = 'Noten konnten nicht geladen werden: ' . $exception->getMessage();
}

try {
    $exams = kaschuso_fetch_exams($session);
} catch (RuntimeException $exception) {
    $examsError = 'Prüfungen konnten nicht geladen werden: ' . $exception->getMessage();
} catch (Throwable $exception) {
    $examsError = 'Prüfungen konnten nicht geladen werden: ' . $exception->getMessage();
}

$groupedGrades = [];
$promotion = ['total' => 0.0, 'selected' => []];
if ($gradesError === null) {
    $groupedGrades = group_grades_by_subject($grades);
    $promotion = compute_promotion($groupedGrades);
}

$upcomingExams = $examsError === null ? prepare_upcoming_exams($exams) : [];

$studentClasses = [];
if (is_array($student['regularClasses'] ?? null)) {
    foreach ($student['regularClasses'] as $class) {
        if (!is_array($class)) {
            continue;
        }
        $token = trim((string) ($class['token'] ?? ''));
        $semester = trim((string) ($class['semester'] ?? ''));
        if ($token !== '' && $semester !== '') {
            $studentClasses[] = sprintf('%s (Sem. %s)', $token, $semester);
        } elseif ($token !== '') {
            $studentClasses[] = $token;
        } elseif ($semester !== '') {
            $studentClasses[] = 'Semester ' . $semester;
        }
    }
    $studentClasses = array_values(array_unique($studentClasses));
}

$entryDate = isset($student['entryDate']) ? parse_datetime_value($student['entryDate']) : null;
$birthday = isset($student['birthday']) ? parse_datetime_value($student['birthday']) : null;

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
                <span class="tagline">Verbunden mit <?= htmlspecialchars(school_label($session['school'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <div class="user-info">
                <span><?= htmlspecialchars(session_display_name($session), ENT_QUOTES, 'UTF-8') ?></span>
                <a class="button" href="logout.php">Abmelden</a>
            </div>
        </div>
    </header>

    <main class="container dashboard">
        <section class="grid">
            <article class="card highlight">
                <h2>Anstehende Prüfungen</h2>
                <?php if ($examsError !== null): ?>
                    <div class="alert alert-error"><?= htmlspecialchars($examsError, ENT_QUOTES, 'UTF-8') ?></div>
                <?php elseif (empty($upcomingExams)): ?>
                    <p class="empty">Aktuell stehen keine Prüfungen bevor.</p>
                <?php else: ?>
                    <ul class="timeline">
                        <?php foreach ($upcomingExams as $item): ?>
                            <?php
                                $exam = $item['raw'];
                                $start = $item['start'];
                                $timeText = $start ? $start->format('H:i') : '';
                                $course = htmlspecialchars($exam['courseName'] ?? '', ENT_QUOTES, 'UTF-8');
                                $title = htmlspecialchars($exam['text'] ?? '', ENT_QUOTES, 'UTF-8');
                                $comment = trim((string) ($exam['comment'] ?? ''));
                                $room = trim((string) ($exam['roomId'] ?? $exam['roomToken'] ?? ''));
                                $daysRemaining = null;
                                if ($start instanceof DateTimeInterface) {
                                    $now = new DateTimeImmutable();
                                    $daysRemaining = (int) ceil(($start->getTimestamp() - $now->getTimestamp()) / 86400);
                                }
                            ?>
                            <li data-exam-date="<?= htmlspecialchars($start?->format(DateTimeInterface::ATOM) ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                <div class="timeline-date"><?= htmlspecialchars(format_date_local($start), ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="timeline-content">
                                    <h3><?= $course !== '' ? $course : $title ?></h3>
                                    <?php if ($course !== '' && $title !== '' && $course !== $title): ?>
                                        <p class="meta"><?= $title ?></p>
                                    <?php endif; ?>
                                    <p class="meta">
                                        <?php if ($timeText !== '' && $timeText !== '00:00'): ?><span>⏰ <?= htmlspecialchars($timeText, ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                                        <?php if ($room !== ''): ?><span>📍 <?= htmlspecialchars($room, ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                                    </p>
                                    <?php if ($comment !== ''): ?>
                                        <p><?= htmlspecialchars($comment, ENT_QUOTES, 'UTF-8') ?></p>
                                    <?php endif; ?>
                                    <?php if ($daysRemaining !== null): ?>
                                        <p class="countdown" data-countdown>
                                            <?php if ($daysRemaining > 1): ?>Noch <?= $daysRemaining ?> Tage<?php elseif ($daysRemaining === 1): ?>Noch 1 Tag<?php elseif ($daysRemaining === 0): ?>Heute ist es soweit!<?php else: ?>Prüfung abgeschlossen<?php endif; ?>
                                        </p>
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </article>

            <article class="card stats-card">
                <h2>Stammdaten</h2>
                <?php if ($studentError !== null): ?>
                    <div class="alert alert-error"><?= htmlspecialchars($studentError, ENT_QUOTES, 'UTF-8') ?></div>
                <?php elseif ($student === null): ?>
                    <p class="empty">Keine Stammdaten verfügbar.</p>
                <?php else: ?>
                    <ul class="student-meta">
                        <li><span class="label">Name</span><span><?= htmlspecialchars(trim(($student['firstName'] ?? '') . ' ' . ($student['lastName'] ?? '')), ENT_QUOTES, 'UTF-8') ?></span></li>
                        <?php if (!empty($studentClasses)): ?>
                            <li><span class="label">Klassen</span><span><?= htmlspecialchars(implode(', ', $studentClasses), ENT_QUOTES, 'UTF-8') ?></span></li>
                        <?php endif; ?>
                        <?php if (!empty($student['profil1'])): ?>
                            <li><span class="label">Profil</span><span><?= htmlspecialchars($student['profil1'], ENT_QUOTES, 'UTF-8') ?></span></li>
                        <?php endif; ?>
                        <?php if ($entryDate instanceof DateTimeInterface): ?>
                            <li><span class="label">Seit</span><span><?= htmlspecialchars(format_date_local($entryDate), ENT_QUOTES, 'UTF-8') ?></span></li>
                        <?php endif; ?>
                        <?php if ($birthday instanceof DateTimeInterface): ?>
                            <li><span class="label">Geburtstag</span><span><?= htmlspecialchars(format_date_local($birthday), ENT_QUOTES, 'UTF-8') ?></span></li>
                        <?php endif; ?>
                        <?php if (!empty($student['email'])): ?>
                            <li><span class="label">Schul-E-Mail</span><span><?= htmlspecialchars($student['email'], ENT_QUOTES, 'UTF-8') ?></span></li>
                        <?php endif; ?>
                    </ul>
                <?php endif; ?>
            </article>

            <article class="card promotions-card">
                <h2>Promotionspunkte</h2>
                <?php if ($gradesError !== null): ?>
                    <div class="alert alert-error"><?= htmlspecialchars($gradesError, ENT_QUOTES, 'UTF-8') ?></div>
                <?php elseif (empty($groupedGrades)): ?>
                    <p class="empty">Noch keine Noten vorhanden.</p>
                <?php else: ?>
                    <p class="promotion-total"><?= number_format((float) $promotion['total'], 1, '.', '') ?> Punkte</p>
                    <?php if (!empty($promotion['selected'])): ?>
                        <ul class="promotion-list">
                            <?php foreach ($promotion['selected'] as $item): ?>
                                <li>
                                    <span><?= htmlspecialchars($item['subject'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <span><?= number_format((float) $item['rounded_half'], 1, '.', '') ?> · Ø <?= htmlspecialchars($item['average_formatted'], ENT_QUOTES, 'UTF-8') ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <p class="promotion-hint">Die fünf tiefsten Fachdurchschnitte werden auf halbe Noten gerundet und summiert.</p>
                    <?php else: ?>
                        <p class="empty">Keine Fächer für die Promotionsberechnung gefunden.</p>
                    <?php endif; ?>
                <?php endif; ?>
            </article>
        </section>

        <section class="card grades-card">
            <div class="grades-card__header">
                <div>
                    <h2>Notenübersicht</h2>
                    <p>Alle Noten werden live aus dem Kaschuso geladen und nach Fach gruppiert.</p>
                </div>
            </div>
            <?php if ($gradesError !== null): ?>
                <div class="alert alert-error"><?= htmlspecialchars($gradesError, ENT_QUOTES, 'UTF-8') ?></div>
            <?php elseif (empty($groupedGrades)): ?>
                <p class="empty">Es sind noch keine Noten hinterlegt.</p>
            <?php else: ?>
                <div class="grade-averages">
                    <?php foreach ($groupedGrades as $subject => $data): ?>
                        <div class="subject-pill">
                            <span class="subject-pill__name"><?= htmlspecialchars($subject, ENT_QUOTES, 'UTF-8') ?></span>
                            <span class="subject-pill__avg">Ø <?= htmlspecialchars($data['average_formatted'], ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="grade-subjects">
                    <?php foreach ($groupedGrades as $subject => $data): ?>
                        <details class="grade-subject">
                            <summary>
                                <span class="grade-subject__title"><?= htmlspecialchars($subject, ENT_QUOTES, 'UTF-8') ?></span>
                                <span class="grade-subject__average">Ø <?= htmlspecialchars($data['average_formatted'], ENT_QUOTES, 'UTF-8') ?></span>
                            </summary>
                            <ul class="grade-list">
                                <?php foreach ($data['grades'] as $grade): ?>
                                    <?php
                                        $title = trim((string) ($grade['title'] ?? $grade['course'] ?? ''));
                                        $title = $title === '' ? 'Note' : $title;
                                        $mark = $grade['mark'] ?? null;
                                        $weight = $grade['weight'] ?? null;
                                        $gradeDate = isset($grade['date']) ? parse_datetime_value($grade['date']) : null;
                                    ?>
                                    <li class="grade-item">
                                        <div class="grade-item__left">
                                            <span class="grade-title"><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></span>
                                            <span class="grade-meta">
                                                <span>Gewichtung: <?= htmlspecialchars(is_numeric($weight) ? format_grade_mark($weight) : ($weight ?? '1'), ENT_QUOTES, 'UTF-8') ?></span>
                                                <span><?= htmlspecialchars(format_date_local($gradeDate), ENT_QUOTES, 'UTF-8') ?></span>
                                            </span>
                                        </div>
                                        <span class="grade-item__mark <?= grade_color_class($mark) ?>"><?= format_grade_mark($mark) ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </details>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
