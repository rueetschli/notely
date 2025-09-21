<?php

declare(strict_types=1);

const DATA_DIR = __DIR__ . '/data';
const SESSIONS_FILE = DATA_DIR . '/sessions.json';
const KASCHUSO_BASE_URL = 'https://kaschuso.so.ch/public';
const AUTH_CLIENT_ID = 'ppyybShnMerHdtBQ';
const AUTH_STATE = 'Y2p5M2NJUUh1YV9-Nmh1TXc4NHZYVy1sYUdTNzB5a3pWa3cwWFVIS0UzWkNi';
const APP_SECRET = 'notely-web-secret-key-change-me';

const SCHOOL_OPTIONS = [
    'KSSO' => 'Kanti Solothurn',
    'GIBSSO' => 'GIBS Solothurn',
    'KBSSO' => 'KBS Solothurn',
    'GIBSGR' => 'GIBS Grenchen',
    'GIBSOL' => 'GIBS Olten',
    'KSOL' => 'Kanti Olten',
    'KBSOL' => 'KBS Olten',
];

function ensure_data_dir(): void
{
    if (!is_dir(DATA_DIR)) {
        mkdir(DATA_DIR, 0775, true);
    }
}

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

function save_json(string $file, $data): void
{
    ensure_data_dir();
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

function app_secret(): string
{
    $secret = getenv('NOTELY_APP_SECRET');
    if (is_string($secret) && $secret !== '') {
        return $secret;
    }

    return APP_SECRET;
}

function encrypt_secret(string $value): string
{
    $key = hash('sha256', app_secret(), true);
    $iv = random_bytes(16);
    $ciphertext = openssl_encrypt($value, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
    if ($ciphertext === false) {
        throw new RuntimeException('Unable to encrypt secret.');
    }

    return base64_encode($iv . $ciphertext);
}

function decrypt_secret(?string $payload): ?string
{
    if ($payload === null || $payload === '') {
        return null;
    }

    $data = base64_decode($payload, true);
    if ($data === false || strlen($data) < 17) {
        return null;
    }

    $iv = substr($data, 0, 16);
    $ciphertext = substr($data, 16);
    $key = hash('sha256', app_secret(), true);

    $plaintext = openssl_decrypt($ciphertext, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
    if ($plaintext === false) {
        return null;
    }

    return $plaintext;
}

function perform_http_request(string $method, string $url, array $headers = [], ?string $body = null): array
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('cURL extension is required to connect to Kaschuso.');
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_TIMEOUT => 30,
        CURLOPT_ENCODING => '',
        CURLOPT_USERAGENT => 'NotelyWeb/1.0 (+https://kaschuso.so.ch)',
    ]);

    if (!empty($headers)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }

    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }

    $rawResponse = curl_exec($ch);
    if ($rawResponse === false) {
        $error = curl_error($ch);
        curl_close($ch);
        throw new RuntimeException('HTTP request failed: ' . $error);
    }

    $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    $headerString = substr($rawResponse, 0, $headerSize);
    $bodyString = substr($rawResponse, $headerSize);

    $headerBlocks = preg_split('/\r?\n\r?\n/', trim($headerString));
    $lastBlock = $headerBlocks !== false ? end($headerBlocks) : '';
    $headersAssoc = [];

    if (is_string($lastBlock)) {
        $lines = preg_split('/\r?\n/', trim($lastBlock));
        if ($lines !== false) {
            foreach ($lines as $line) {
                if (strpos($line, ':') !== false) {
                    [$name, $value] = explode(':', $line, 2);
                    $headersAssoc[strtolower(trim($name))][] = trim($value);
                }
            }
        }
    }

    return [
        'status' => $status,
        'headers' => $headersAssoc,
        'body' => $bodyString,
    ];
}

function kaschuso_authorize(string $school, string $username, string $password): array
{
    $schoolSlug = strtolower($school);
    $url = sprintf('%s/%s/authorize.php', KASCHUSO_BASE_URL, $schoolSlug);

    $payload = http_build_query([
        'login' => $username,
        'passwort' => $password,
        'response_type' => 'token',
        'client_id' => AUTH_CLIENT_ID,
        'state' => AUTH_STATE,
    ], '', '&', PHP_QUERY_RFC3986);

    $response = perform_http_request('POST', $url, [
        'Content-Type: application/x-www-form-urlencoded',
        'Accept: application/json, text/html;q=0.9,*/*;q=0.1',
    ], $payload);

    if ($response['status'] === 302 && isset($response['headers']['location'][0])) {
        $location = $response['headers']['location'][0];
        $normalized = str_replace('#', '?', $location);
        $parts = parse_url($normalized);
        parse_str($parts['query'] ?? '', $query);
        if (!empty($query['access_token'])) {
            return [
                'access_token' => $query['access_token'],
                'raw_location' => $location,
            ];
        }
    }

    if ($response['status'] === 200) {
        if (stripos($response['body'], 'schulnetz-mobile') !== false) {
            throw new RuntimeException('Bitte melde dich zuerst einmal über schulnetz-mobile an und versuche es erneut.');
        }
    }

    throw new RuntimeException('Die Anmeldung ist fehlgeschlagen. Bitte überprüfe Zugangsdaten und Schule.');
}

function kaschuso_fetch_json(array &$session, string $path): array
{
    if (!isset($session['school'], $session['access_token'])) {
        throw new RuntimeException('Keine gültige Sitzung vorhanden.');
    }

    $url = sprintf('%s/%s%s', KASCHUSO_BASE_URL, $session['school'], $path);
    $headers = [
        'Accept: application/json',
        'Authorization: Bearer ' . $session['access_token'],
    ];

    $response = perform_http_request('GET', $url, $headers);

    if ($response['status'] === 401) {
        $password = decrypt_secret($session['password_secret'] ?? null);
        if ($password === null) {
            throw new RuntimeException('Anmeldung ist abgelaufen. Bitte erneut einloggen.');
        }

        $auth = kaschuso_authorize($session['school'], $session['username'], $password);
        $session['access_token'] = $auth['access_token'];
        update_session($session);

        $headers[1] = 'Authorization: Bearer ' . $session['access_token'];
        $response = perform_http_request('GET', $url, $headers);
    }

    if ($response['status'] !== 200) {
        throw new RuntimeException('Kaschuso API Fehler (HTTP ' . $response['status'] . ').');
    }

    $decoded = json_decode($response['body'], true);
    if ($decoded === null && json_last_error() !== JSON_ERROR_NONE) {
        throw new RuntimeException('Antwort konnte nicht verarbeitet werden.');
    }

    return $decoded;
}

function kaschuso_fetch_student(array &$session): array
{
    return kaschuso_fetch_json($session, '/rest/v1/me');
}

function kaschuso_fetch_grades(array &$session): array
{
    return kaschuso_fetch_json($session, '/rest/v1/me/grades');
}

function kaschuso_fetch_exams(array &$session): array
{
    return kaschuso_fetch_json($session, '/rest/v1/me/exams');
}

function app_get_current_session(): ?array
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
    if (!isset($session['username'], $session['school'], $session['access_token'], $session['password_secret'], $session['expires'])) {
        unset($sessions[$token]);
        save_json(SESSIONS_FILE, $sessions);
        setcookie('auth_token', '', time() - 3600, '/');
        return null;
    }

    if ((int) $session['expires'] < time()) {
        unset($sessions[$token]);
        save_json(SESSIONS_FILE, $sessions);
        setcookie('auth_token', '', time() - 3600, '/');
        return null;
    }

    $session['expires'] = time() + (86400 * 30);
    $sessions[$token] = $session;
    save_json(SESSIONS_FILE, $sessions);
    setcookie('auth_token', $token, $session['expires'], '/', '', false, true);

    $session['__token'] = $token;
    return $session;
}

function require_login(): array
{
    $session = app_get_current_session();
    if ($session === null) {
        header('Location: login.php');
        exit;
    }

    return $session;
}

function create_session(string $username, string $school, string $accessToken, string $password): array
{
    $token = bin2hex(random_bytes(32));
    $sessionData = [
        'username' => $username,
        'school' => strtolower($school),
        'access_token' => $accessToken,
        'password_secret' => encrypt_secret($password),
        'token_acquired' => time(),
        'expires' => time() + (86400 * 30),
    ];

    $sessions = load_json(SESSIONS_FILE, []);
    $sessions[$token] = $sessionData;
    save_json(SESSIONS_FILE, $sessions);
    setcookie('auth_token', $token, $sessionData['expires'], '/', '', false, true);

    $sessionData['__token'] = $token;
    return $sessionData;
}

function update_session(array &$session): void
{
    if (!isset($session['__token'])) {
        throw new RuntimeException('Session token missing.');
    }

    $token = $session['__token'];
    $sessionCopy = $session;
    unset($sessionCopy['__token']);
    $sessionCopy['expires'] = time() + (86400 * 30);

    $sessions = load_json(SESSIONS_FILE, []);
    $sessions[$token] = $sessionCopy;
    save_json(SESSIONS_FILE, $sessions);
    setcookie('auth_token', $token, $sessionCopy['expires'], '/', '', false, true);
}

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

function session_display_name(array $session): string
{
    if (!empty($session['student_name'])) {
        return $session['student_name'];
    }

    return $session['username'];
}

function school_label(string $code): string
{
    $code = strtoupper($code);
    return SCHOOL_OPTIONS[$code] ?? $code;
}
