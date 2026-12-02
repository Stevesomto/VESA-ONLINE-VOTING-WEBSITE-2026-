<?php
declare(strict_types=1);

/*
 * Secrets come from real environment variables first, then from an env file.
 * Search order for the file:
 *   1. the path in the VESA_ENV_FILE environment variable
 *   2. vesa_vote.env one folder ABOVE the website folder (recommended on hosting)
 *   3. .env inside the website folder (blocked from the web by .htaccess)
 */

function env_parse_file(string $path): array
{
    $values = [];
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = array_map('trim', explode('=', $line, 2));
        if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[-1] === $value[0]) {
            $value = substr($value, 1, -1);
        }
        $values[$key] = $value;
    }
    return $values;
}

function env_load(): array
{
    static $values = null;
    if ($values !== null) {
        return $values;
    }
    $root = dirname(__DIR__);
    $candidates = array_filter([getenv('VESA_ENV_FILE') ?: null, dirname($root) . '/vesa_vote.env', $root . '/.env']);
    $values = [];
    foreach ($candidates as $file) {
        if (is_file($file) && is_readable($file)) {
            $values = env_parse_file($file);
            break;
        }
    }
    // The acceptance test runner points the site at a throwaway database. Never honoured in production.
    $testing = $root . '/storage/testing.env';
    if (($values['APP_ENV'] ?? '') === 'development' && is_file($testing)) {
        $values = array_merge($values, env_parse_file($testing));
    }
    return $values;
}

function env(string $key, string|int|bool|null $default = null): string|int|bool|null
{
    $real = getenv($key);
    if ($real !== false && $real !== '') {
        return $real;
    }
    return env_load()[$key] ?? $default;
}

function env_bool(string $key, bool $default = false): bool
{
    $v = env($key);
    return $v === null ? $default : in_array(strtolower((string) $v), ['1', 'true', 'yes', 'on'], true);
}

function env_int(string $key, int $default): int
{
    $v = env($key);
    return $v === null || $v === '' ? $default : (int) $v;
}
