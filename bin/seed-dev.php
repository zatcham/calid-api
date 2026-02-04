#!/usr/bin/env php
<?php
/**
 * Simple dev database seeding script.
 * 
 * Usage:
 *   php bin/seed-dev.php          # Seed with fixtures
 *   php bin/seed-dev.php --fresh  # Drop, create, migrate, then seed
 */

if (php_sapi_name() !== 'cli') {
    exit('This script must be run from the command line.');
}

$projectDir = dirname(__DIR__);
chdir($projectDir);

// Check environment
$env = getenv('APP_ENV') ?: 'dev';
if ($env === 'prod') {
    echo "\033[31mError: Cannot run seeder in production!\033[0m\n";
    exit(1);
}

$fresh = in_array('--fresh', $argv);

echo "\033[34m=== Calid Dev Database Seeder ===\033[0m\n\n";

if ($fresh) {
    echo "\033[33m[1/4] Dropping database...\033[0m\n";
    passthru('php bin/console doctrine:database:drop --force --if-exists', $code);
    if ($code !== 0) exit($code);

    echo "\033[33m[2/4] Creating database...\033[0m\n";
    passthru('php bin/console doctrine:database:create', $code);
    if ($code !== 0) exit($code);

    echo "\033[33m[3/4] Running migrations...\033[0m\n";
    passthru('php bin/console doctrine:migrations:migrate --no-interaction', $code);
    if ($code !== 0) exit($code);

    echo "\033[33m[4/4] Loading fixtures...\033[0m\n";
} else {
    echo "\033[33m[1/1] Loading fixtures...\033[0m\n";
}

passthru('php bin/console doctrine:fixtures:load --group=dev --no-interaction', $code);
if ($code !== 0) exit($code);

echo "\n\033[32m✓ Database seeded successfully!\033[0m\n";
echo "\n\033[36mTest accounts:\033[0m\n";
echo "  admin@example.com / password123 (Admin)\n";
echo "  user@example.com  / password123 (User)\n";
echo "  2fa@example.com   / password123 (2FA enabled)\n";
