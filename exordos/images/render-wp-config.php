<?php
/**
 * Renders /opt/wordpress/wp-config.php from the environment the realm
 * writes (images/run.sh loads the env file before this script runs).
 *
 * WordPress reads its database settings and secrets only as constants,
 * never from the environment, so this bridge must run before the first
 * request and again after every update (the root disk is a fresh image).
 * Boolean settings are converted with filter_var(): a plain getenv()
 * cast would take the string "false" as true.
 */

function env(string $name, ?string $default = null): ?string
{
    $value = getenv($name);
    return ($value === false || $value === '') ? $default : $value;
}

function env_bool(string $name, bool $default): bool
{
    $value = env($name);
    return $value === null ? $default : filter_var($value, FILTER_VALIDATE_BOOLEAN);
}

function define_line(string $name, $value): string
{
    return sprintf("define('%s', %s);\n", $name, var_export($value, true));
}

$required = [
    'DB_NAME', 'DB_USER', 'DB_PASSWORD',
    'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY',
    'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT',
];
$missing = array_values(array_filter($required, static fn ($k) => env($k) === null));
if ($missing) {
    fwrite(STDERR, "render-wp-config.php: no value in the environment for: " . implode(', ', $missing) . "\n");
    exit(1);
}

$dbHost = env('DB_HOST', '127.0.0.1');
$dbPort = env('DB_PORT', '3306');
// DB_HOST takes host, host:port or a socket path; the env file keeps the
// port separate, so join them unless the host already carries one.
if (!str_contains($dbHost, ':') && !str_starts_with($dbHost, '/') && $dbPort !== null) {
    $dbHost .= ':' . $dbPort;
}

$publicUrl = rtrim((string) env('EXORDOS_PUBLIC_URL', ''), '/');
$home = rtrim((string) env('WP_HOME', $publicUrl), '/');
$siteUrl = rtrim((string) env('WP_SITEURL', $home), '/');

$config = "<?php\n";
$config .= "// Rendered by exordos/images/render-wp-config.php from the environment. Do not edit.\n";
$config .= define_line('DB_NAME', env('DB_NAME'));
$config .= define_line('DB_USER', env('DB_USER'));
$config .= define_line('DB_PASSWORD', env('DB_PASSWORD'));
$config .= define_line('DB_HOST', $dbHost);
$config .= define_line('DB_CHARSET', 'utf8mb4');
$config .= define_line('DB_COLLATE', '');
$config .= "\n";
foreach (['AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT'] as $key) {
    $config .= define_line($key, env($key));
}
$config .= "\n";
$config .= define_line('WP_HOME', $home);
$config .= define_line('WP_SITEURL', $siteUrl);
// The wp-content root lives on the data disk; its public URL follows WP_HOME.
$config .= define_line('WP_CONTENT_DIR', '/var/lib/wordpress/wp-content');
$config .= define_line('WP_CONTENT_URL', $home . '/wp-content');
$config .= "\n";
$config .= define_line('WP_DEBUG', env_bool('WP_DEBUG', false));
$config .= define_line('WP_ENVIRONMENT_TYPE', env('WP_ENVIRONMENT_TYPE', 'production'));
if (env('DISABLE_WP_CRON') !== null) {
    $config .= define_line('DISABLE_WP_CRON', env_bool('DISABLE_WP_CRON', false));
}
$config .= define_line('FORCE_SSL_ADMIN', env_bool('FORCE_SSL_ADMIN', true));
$config .= define_line('DISALLOW_FILE_EDIT', env_bool('DISALLOW_FILE_EDIT', true));
// Switched off (the plan's dependencies): core updates and every outbound
// wp_remote_* call - update checks, news feeds, oEmbed lookups, language
// pack downloads. The AI surface is removed entirely; no provider ships.
$config .= define_line('WP_AUTO_UPDATE_CORE', env_bool('WP_AUTO_UPDATE_CORE', false));
$config .= define_line('WP_HTTP_BLOCK_EXTERNAL', env_bool('WP_HTTP_BLOCK_EXTERNAL', true));
$config .= define_line('WP_AI_SUPPORT', env_bool('WP_AI_SUPPORT', false));
$config .= "\n";
$config .= "\$table_prefix = 'wp_';\n";
$config .= "\n";
$config .= "require_once ABSPATH . 'wp-settings.php';\n";

$path = '/opt/wordpress/wp-config.php';
file_put_contents($path . '.tmp', $config);
chmod($path . '.tmp', 0640);
chown($path . '.tmp', 'root');
chgrp($path . '.tmp', 'www-data');
rename($path . '.tmp', $path);
