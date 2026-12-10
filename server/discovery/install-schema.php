<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/bootstrap.php';

$database = bc_database();
$definitions = [
    'subscriptions' => "
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        email varchar(254) NOT NULL,
        email_hash char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        kit_subscriber_id bigint unsigned DEFAULT NULL,
        status varchar(16) NOT NULL DEFAULT 'pending',
        preferences longtext NOT NULL,
        consent_version varchar(32) NOT NULL,
        consented_at datetime NOT NULL,
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY email_hash (email_hash),
        UNIQUE KEY kit_subscriber_id (kit_subscriber_id),
        KEY status (status)
    ",
    'devices' => "
        token_hash char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        subscription_id bigint unsigned NOT NULL,
        client_revision bigint unsigned NOT NULL DEFAULT 0,
        created_at datetime NOT NULL,
        last_seen_at datetime NOT NULL,
        expires_at datetime NOT NULL,
        PRIMARY KEY (token_hash),
        KEY subscription_id (subscription_id),
        KEY expires_at (expires_at)
    ",
    'tokens' => "
        token_hash char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        subscription_id bigint unsigned NOT NULL,
        purpose varchar(16) NOT NULL,
        created_at datetime NOT NULL,
        expires_at datetime NOT NULL,
        used_at datetime DEFAULT NULL,
        PRIMARY KEY (token_hash),
        KEY subscription_id (subscription_id),
        KEY expires_at (expires_at)
    ",
    'deliveries' => "
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        dedupe_key char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        subscription_id bigint unsigned NOT NULL,
        look_ids longtext NOT NULL,
        state varchar(16) NOT NULL DEFAULT 'pending',
        kit_tag_id bigint unsigned DEFAULT NULL,
        kit_broadcast_id bigint unsigned DEFAULT NULL,
        content_hash char(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
        attempts int unsigned NOT NULL DEFAULT 0,
        next_attempt_at datetime NOT NULL,
        lease_until datetime DEFAULT NULL,
        last_error varchar(128) DEFAULT NULL,
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY dedupe_key (dedupe_key),
        UNIQUE KEY kit_broadcast_id (kit_broadcast_id),
        KEY subscription_id (subscription_id),
        KEY ready (state, next_attempt_at)
    ",
    'limits' => "
        bucket_key char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        hits int unsigned NOT NULL DEFAULT 0,
        expires_at datetime NOT NULL,
        PRIMARY KEY (bucket_key),
        KEY expires_at (expires_at)
    ",
];

foreach ($definitions as $name => $columns) {
    $sql = 'CREATE TABLE IF NOT EXISTS `' . bc_table($name) . '` (' .
        $columns . ') ENGINE=InnoDB ' . $database->get_charset_collate();
    if ($database->query($sql) === false) {
        throw new RuntimeException('Discovery table setup failed: ' . $name);
    }
}
echo "Discovery tables created or already present. No subscribers changed.\n";
