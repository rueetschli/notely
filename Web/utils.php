<?php

declare(strict_types=1);

const DATA_DIR = __DIR__ . '/data';
const USERS_FILE = DATA_DIR . '/users.json';
const SESSIONS_FILE = DATA_DIR . '/sessions.json';
const EXAMS_FILE = DATA_DIR . '/exams.json';
const GRADES_FILE = DATA_DIR . '/grades.json';
const PROMOTIONS_FILE = DATA_DIR . '/promotions.json';

/**
 * Load and decode JSON data from a file.
 *
 * @param string $file Absolute path to the JSON file.
 * @param mixed $default Default value to return if the file is missing.
 * @return mixed
 */
function load_json(string $file, $default = [])
{
    if (!file_exists($file)) {
        return $default;
    }

    $contents = file_get_contents($file);
    if ($contents === false || $contents === '') {
        return $default;
    }

    $data = json_decode($contents, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        return $default;
    }

    return $data;
}

/**
 * Encode and save data to a JSON file with file locking to avoid race conditions.
 *
 * @param string $file
 * @param mixed $data
 * @return void
 */
function save_json(string $file, $data): void
{
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        throw new RuntimeException('Unable to encode JSON data.');
    }

    $tempFile = $file . '.tmp';
    if (file_put_contents($tempFile, $json, LOCK_EX) === false) {
        throw new RuntimeException('Unable to write JSON data.');
    }

    rename($tempFile, $file);
}

/**
 * Retrieve an associative array of the current user or null if unauthenticated.
 *
 * @return array|null
 */
function app_get_current_user(): ?array
{
    if (empty($_COOKIE['auth_token'])) {
        return null;
    }

    $token = $_COOKIE['auth_token'];
    $sessions = load_json(SESSIONS_FILE, []);

    if (!isset($sessions[$token])) {
        return null;
    }

    $session = $sessions[$token];
    if (!isset($session['username'], $session['expires']) || $session['expires'] < time()) {
        unset($sessions[$token]);
        save_json(SESSIONS_FILE, $sessions);
        setcookie('auth_token', '', time() - 3600, '/');
        return null;
    }

    // Extend the session automatically for active users (30 days).
    $session['expires'] = time() + (86400 * 30);
    $sessions[$token] = $session;
    save_json(SESSIONS_FILE, $sessions);
    setcookie('auth_token', $token, $session['expires'], '/', '', false, true);

    $user = find_user($session['username']);
    return $user;
}

/**
 * Ensure that the current page is only accessible for authenticated users.
 * Redirects to the login page if no user is logged in.
 *
 * @return array
 */
function require_login(): array
{
    $user = app_get_current_user();
    if ($user === null) {
        header('Location: login.php');
        exit;
    }

    return $user;
}

/**
 * Find a user by username.
 *
 * @param string $username
 * @return array|null
 */
function find_user(string $username): ?array
{
    $users = load_json(USERS_FILE, []);
    foreach ($users as $user) {
        if (($user['username'] ?? '') === $username) {
            return $user;
        }
    }

    return null;
}

/**
 * Attempt to authenticate a user and return the user data when successful.
 *
 * @param string $username
 * @param string $password
 * @return array|null
 */
function authenticate(string $username, string $password): ?array
{
    $user = find_user($username);
    if ($user === null) {
        return null;
    }

    $hash = $user['password_hash'] ?? '';
    if (!password_verify($password, $hash)) {
        return null;
    }

    return $user;
}

/**
 * Create a persistent session for a user and return the token.
 *
 * @param string $username
 * @return string
 */
function create_session(string $username): string
{
    $sessions = load_json(SESSIONS_FILE, []);
    $token = bin2hex(random_bytes(32));

    $sessions[$token] = [
        'username' => $username,
        'expires' => time() + (86400 * 30),
    ];

    save_json(SESSIONS_FILE, $sessions);
    setcookie('auth_token', $token, $sessions[$token]['expires'], '/', '', false, true);

    return $token;
}

/**
 * Remove the current session when logging out.
 *
 * @return void
 */
function destroy_session(): void
{
    if (empty($_COOKIE['auth_token'])) {
        return;
    }

    $token = $_COOKIE['auth_token'];
    $sessions = load_json(SESSIONS_FILE, []);
    if (isset($sessions[$token])) {
        unset($sessions[$token]);
        save_json(SESSIONS_FILE, $sessions);
    }

    setcookie('auth_token', '', time() - 3600, '/');
}

/**
 * Retrieve all exams for a user sorted by date.
 *
 * @param string $username
 * @return array
 */
function get_user_exams(string $username): array
{
    $exams = load_json(EXAMS_FILE, []);
    $filtered = array_values(array_filter($exams, static function ($exam) use ($username) {
        return ($exam['username'] ?? '') === $username;
    }));

    usort($filtered, static function ($a, $b) {
        return strtotime($a['date'] ?? 'now') <=> strtotime($b['date'] ?? 'now');
    });

    return $filtered;
}

/**
 * Append a new exam entry for a user.
 *
 * @param string $username
 * @param array $data
 * @return void
 */
function add_exam(string $username, array $data): void
{
    $exams = load_json(EXAMS_FILE, []);
    $exams[] = [
        'username' => $username,
        'title' => trim($data['title'] ?? ''),
        'date' => trim($data['date'] ?? ''),
        'time' => trim($data['time'] ?? ''),
        'location' => trim($data['location'] ?? ''),
        'description' => trim($data['description'] ?? ''),
    ];

    save_json(EXAMS_FILE, $exams);
}

/**
 * Retrieve all grade entries for a user sorted by date descending.
 *
 * @param string $username
 * @return array
 */
function get_user_grades(string $username): array
{
    $grades = load_json(GRADES_FILE, []);
    $filtered = array_values(array_filter($grades, static function ($grade) use ($username) {
        return ($grade['username'] ?? '') === $username;
    }));

    usort($filtered, static function ($a, $b) {
        return strtotime($b['date'] ?? 'now') <=> strtotime($a['date'] ?? 'now');
    });

    return $filtered;
}

/**
 * Add a grade entry for a user.
 *
 * @param string $username
 * @param array $data
 * @return void
 */
function add_grade(string $username, array $data): void
{
    $grades = load_json(GRADES_FILE, []);
    $grades[] = [
        'username' => $username,
        'course' => trim($data['course'] ?? ''),
        'description' => trim($data['description'] ?? ''),
        'date' => trim($data['date'] ?? ''),
        'grade' => trim($data['grade'] ?? ''),
    ];

    save_json(GRADES_FILE, $grades);
}

/**
 * Retrieve promotions (achievement) entries for a user sorted by date descending.
 *
 * @param string $username
 * @return array
 */
function get_user_promotions(string $username): array
{
    $entries = load_json(PROMOTIONS_FILE, []);
    $filtered = array_values(array_filter($entries, static function ($entry) use ($username) {
        return ($entry['username'] ?? '') === $username;
    }));

    usort($filtered, static function ($a, $b) {
        return strtotime($b['date'] ?? 'now') <=> strtotime($a['date'] ?? 'now');
    });

    return $filtered;
}

/**
 * Add a promotion entry for a user.
 *
 * @param string $username
 * @param array $data
 * @return void
 */
function add_promotion(string $username, array $data): void
{
    $entries = load_json(PROMOTIONS_FILE, []);
    $entries[] = [
        'username' => $username,
        'title' => trim($data['title'] ?? ''),
        'points' => (int) ($data['points'] ?? 0),
        'date' => trim($data['date'] ?? ''),
        'description' => trim($data['description'] ?? ''),
    ];

    save_json(PROMOTIONS_FILE, $entries);
}

/**
 * Sum promotion points for a given user.
 *
 * @param string $username
 * @return int
 */
function calculate_promotion_points(string $username): int
{
    $entries = get_user_promotions($username);
    $total = 0;
    foreach ($entries as $entry) {
        $total += (int) ($entry['points'] ?? 0);
    }

    return $total;
}
