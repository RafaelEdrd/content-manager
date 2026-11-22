<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/Database.php';

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$email = strtolower(trim(getenv('ADMIN_EMAIL') ?: ''));
$password = getenv('ADMIN_PASSWORD') ?: '';
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12) {
    fwrite(STDERR, "Set ADMIN_EMAIL and ADMIN_PASSWORD (at least 12 characters).\n");
    exit(1);
}
$role = getenv('ADMIN_ROLE') ?: 'publisher';
if (!in_array($role, ['editor', 'publisher'], true)) {
    throw new RuntimeException('ADMIN_ROLE must be editor or publisher.');
}
$db = \Site\Database::connect();
$stmt = $db->prepare('INSERT INTO users (email, display_name, password_hash, role) VALUES (?, ?, ?, ?)');
$stmt->execute([$email, 'Site editor', password_hash($password, PASSWORD_DEFAULT), $role]);
fwrite(STDOUT, "Editor created. Remove ADMIN_PASSWORD from your shell history/environment after use.\n");
