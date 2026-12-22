<?php

/**
 * Resolve a sensible default ARKAS database path based on the current user profile.
 */
$appData = getenv('APPDATA');
$defaultDbPath = $appData
    ? rtrim($appData, '\\/') . DIRECTORY_SEPARATOR . 'Arkas' . DIRECTORY_SEPARATOR . 'arkas.db'
    : dirname(__DIR__) . '/storage/app/private/arkas.db';

/**
 * Try to locate the ARKAS SQLite DLL in common installation directories.
 */
$dllCandidates = [
    env('ARKAS_SQLITE_DLL'),
    'C:\\Program Files\\Arkas\\resources\\app\\.webpack\\main\\print\\app-x64\\sqlite3.dll',
    'C:\\Program Files (x86)\\Arkas\\resources\\app\\.webpack\\main\\print\\app-x64\\sqlite3.dll',
];
$dllPath = '';
foreach ($dllCandidates as $candidate) {
    if (is_string($candidate) && $candidate !== '' && file_exists($candidate)) {
        $dllPath = $candidate;
        break;
    }
}
if ($dllPath === '') {
    $dllPath = $dllCandidates[1];
}

$baseDir = dirname($dllPath);
$cryptoCandidates = [
    env('ARKAS_CRYPTO_DLL'),
    $baseDir . '\\libcrypto-1_1-x64.dll',
];
$cryptoPath = '';
foreach ($cryptoCandidates as $candidate) {
    if (is_string($candidate) && $candidate !== '' && file_exists($candidate)) {
        $cryptoPath = $candidate;
        break;
    }
}
if ($cryptoPath === '') {
    $cryptoPath = $cryptoCandidates[1];
}

$sslCandidates = [
    env('ARKAS_SSL_DLL'),
    $baseDir . '\\libssl-1_1-x64.dll',
];
$sslPath = '';
foreach ($sslCandidates as $candidate) {
    if (is_string($candidate) && $candidate !== '' && file_exists($candidate)) {
        $sslPath = $candidate;
        break;
    }
}
if ($sslPath === '') {
    $sslPath = $sslCandidates[1];
}

return [
    /*
    |--------------------------------------------------------------------------
    | ARKAS Database Configuration
    |--------------------------------------------------------------------------
    */
    'path' => env('ARKAS_DB_PATH', $defaultDbPath),

    'password' => env('ARKAS_DB_PASSWORD', ''),

    'dll' => env('ARKAS_SQLITE_DLL', $dllPath),

    /*
     | Override the ARKAS binary that embeds the shared DB passphrase.
     | Normally resolved automatically from the sqlite3.dll directory.
     */
    'print_exe' => env('ARKAS_PRINT_EXE', ''),

    'crypto_dll' => env('ARKAS_CRYPTO_DLL', $cryptoPath),

    'ssl_dll' => env('ARKAS_SSL_DLL', $sslPath),

    /*
    |--------------------------------------------------------------------------
    | Session binding
    |--------------------------------------------------------------------------
    |
    | When enabled, every login token is bound to the school identity read from
    | arkas.db. Replacing the database revokes the token on the next request.
    | Disabled only in the hermetic test suite unless a test opts in.
    |
    */
    'session_binding' => env('ARKAS_SESSION_BINDING', true),

    /*
    |--------------------------------------------------------------------------
    | Developer gate
    |--------------------------------------------------------------------------
    |
    | Informasi diagnosa koneksi dan form passphrase manual hanya ditampilkan
    | setelah sandi pengembang dimasukkan di halaman Pengaturan.
    |
    */
    'dev_password' => env('KASBOS_DEV_PASSWORD', env('LAPBOS_DEV_PASSWORD', 'kasbos-dev')),
];