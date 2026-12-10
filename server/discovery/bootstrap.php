<?php
declare(strict_types=1);

require_once __DIR__ . '/kit-client.php';

function bc_config(): array
{
    static $config = null;
    if ($config !== null) return $config;
    $path = __DIR__ . '/.env.local';
    if (!is_file($path) || !is_readable($path) || is_link($path)) {
        throw new RuntimeException('Discovery configuration is unavailable.');
    }
    $permissions = fileperms($path);
    if ($permissions === false || ($permissions & 0077) !== 0) {
        throw new RuntimeException('Discovery configuration must be private.');
    }
    $values = @parse_ini_file($path, false, INI_SCANNER_RAW);
    if (!is_array($values)) {
        throw new RuntimeException('Discovery configuration is invalid.');
    }
    foreach (['KIT_API_KEY', 'BC_SIGNING_KEY', 'BC_FROM_EMAIL'] as $name) {
        if (!isset($values[$name]) || !is_string($values[$name]) ||
            $values[$name] === '' || preg_match('/[\r\n]/', $values[$name])) {
            throw new RuntimeException('Discovery configuration is incomplete.');
        }
    }
    if (!preg_match('/^[a-f0-9]{64}$/', $values['BC_SIGNING_KEY']) ||
        !filter_var($values['BC_FROM_EMAIL'], FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Discovery configuration is invalid.');
    }
    $enabled = $values['BC_DELIVERY_ENABLED'] ?? '0';
    if (!in_array($enabled, ['0', '1'], true)) {
        throw new RuntimeException('Discovery delivery setting is invalid.');
    }
    $testEmail = $values['BC_TEST_EMAIL'] ?? '';
    if (!is_string($testEmail) ||
        ($testEmail !== '' && !filter_var($testEmail, FILTER_VALIDATE_EMAIL))) {
        throw new RuntimeException('Discovery test recipient is invalid.');
    }
    $config = [
        'kit_key' => $values['KIT_API_KEY'],
        'signing_key' => $values['BC_SIGNING_KEY'],
        'from_email' => $values['BC_FROM_EMAIL'],
        'delivery_enabled' => $enabled === '1',
        'test_email' => strtolower($testEmail),
    ];
    return $config;
}

function bc_database(): wpdb
{
    static $database = null;
    if ($database instanceof wpdb) return $database;
    $loader = dirname(__DIR__) . '/public_html/wp-load.php';
    if (!is_file($loader)) {
        throw new RuntimeException('The existing database is unavailable.');
    }
    if (!defined('SHORTINIT')) define('SHORTINIT', true);
    require_once $loader;
    if (!isset($GLOBALS['wpdb']) || !($GLOBALS['wpdb'] instanceof wpdb)) {
        throw new RuntimeException('The existing database is unavailable.');
    }
    $database = $GLOBALS['wpdb'];
    $database->suppress_errors(true);
    $database->hide_errors();
    return $database;
}

function bc_table(string $name): string
{
    if (!in_array($name, ['subscriptions', 'devices', 'tokens', 'deliveries', 'limits'], true)) {
        throw new InvalidArgumentException('Unknown discovery table.');
    }
    $prefix = bc_database()->prefix;
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $prefix)) {
        throw new RuntimeException('The database prefix is invalid.');
    }
    return $prefix . 'bc_discovery_' . $name;
}

function bc_kit(): BCKitClient
{
    return new BCKitClient(bc_config()['kit_key']);
}
