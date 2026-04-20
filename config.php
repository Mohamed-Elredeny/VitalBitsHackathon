<?php
// ---------- PHP 7 compatibility polyfills ----------
if (!function_exists('str_ends_with')) {
    function str_ends_with(string $haystack, string $needle): bool {
        return $needle === '' || substr($haystack, -strlen($needle)) === $needle;
    }
}
if (!function_exists('str_starts_with')) {
    function str_starts_with(string $haystack, string $needle): bool {
        return strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}
if (!function_exists('str_contains')) {
    function str_contains(string $haystack, string $needle): bool {
        return $needle === '' || strpos($haystack, $needle) !== false;
    }
}

// ---------- MySQL connection ----------
// Environment variables take precedence so you can set real credentials
// on the host without editing this file. Defaults are XAMPP local values.
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: 3306);
define('DB_NAME', getenv('DB_NAME') ?: 'aiu_health');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');

// Optional: drop a config.local.php next to this file to override ANY of the
// above constants on a per-host basis without touching config.php itself.
if (is_file(__DIR__ . '/config.local.php')) {
    require __DIR__ . '/config.local.php';
}

// Base URL path + full app URL — fully auto-detected (works on localhost, subfolders, subdomains, HTTPS).
if (!defined('BASE_URL')) {
    // Walk up from the current script to the app root (the folder that contains index.php).
    $__script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? $_SERVER['PHP_SELF'] ?? '');
    $__base   = rtrim(dirname($__script), '/');
    foreach (['/student','/professor','/admin','/partials','/lib','/assets'] as $__seg) {
        if (str_ends_with($__base, $__seg)) { $__base = substr($__base, 0, -strlen($__seg)); break; }
    }
    if ($__base === '/' || $__base === '.' || $__base === false) $__base = '';
    define('BASE_URL', rtrim($__base, '/'));
}

if (!defined('APP_URL')) {
    $__https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
            || (($_SERVER['SERVER_PORT'] ?? '') == 443);
    $__scheme = $__https ? 'https' : 'http';
    $__host   = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost';
    define('APP_URL', $__scheme . '://' . $__host . BASE_URL);
}

/** Build an absolute path inside the app. Usage: url('/result.php') */
function url(string $path = ''): string {
    return BASE_URL . '/' . ltrim($path, '/');
}

/**
 * Build a TRUE relative URL from the current page to a file in the project root.
 * Works regardless of host or subfolder, with no leading slash. Example:
 *   On /aiu/drEssam/index.php           → asset('asset-14.png') = 'assets/asset-14.png'
 *   On /aiu/drEssam/professor/team.php  → asset('asset-14.png') = '../assets/asset-14.png'
 */
function rel_url(string $path = ''): string {
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? $_SERVER['PHP_SELF'] ?? '');
    $rel    = ltrim(substr($script, strlen(BASE_URL)), '/');     // path under app root
    $depth  = max(0, substr_count($rel, '/'));                   // how many folders deep
    return str_repeat('../', $depth) . ltrim($path, '/');
}

/** Shortcut for assets: asset('asset-14.png') → 'assets/asset-14.png' (relative). */
function asset(string $path = ''): string {
    return rel_url('assets/' . ltrim($path, '/'));
}

session_start();
date_default_timezone_set('UTC');
