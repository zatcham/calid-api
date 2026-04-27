#!/bin/bash
#
# Migration Squash Script
# Squashes migrations older than August 2025 into a baseline migration
#
# WARNING: This script modifies database state and migration files.
# Back up your database before running!
#
# Usage: ./bin/squash-migrations.sh
#

set -e

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="$(dirname "$SCRIPT_DIR")"
MIGRATIONS_DIR="$PROJECT_DIR/migrations"
ARCHIVE_DIR="$MIGRATIONS_DIR/archive"

# Cutoff version - migrations before this will be squashed
CUTOFF_VERSION="Version20250106230046"

echo "=== Migration Squash Script ==="
echo "Project directory: $PROJECT_DIR"
echo "Cutoff version: $CUTOFF_VERSION"
echo ""

# Safety checks
if [ ! -d "$MIGRATIONS_DIR" ]; then
    echo "ERROR: Migrations directory not found at $MIGRATIONS_DIR"
    exit 1
fi

if [ ! -d "$ARCHIVE_DIR" ]; then
    echo "Creating archive directory..."
    mkdir -p "$ARCHIVE_DIR"
fi

# Confirm before proceeding
echo "This script will:"
echo "1. Generate a baseline schema migration"
echo "2. Move old migrations to the archive directory"
echo "3. Update the doctrine_migration_versions table"
echo ""
echo "Make sure you have:"
echo "- Backed up your database"
echo "- Verified all environments are at the same migration state"
echo ""
read -p "Do you want to continue? (yes/no): " CONFIRM

if [ "$CONFIRM" != "yes" ]; then
    echo "Aborted."
    exit 0
fi

echo ""
echo "Step 1: Generating current schema..."
php "$PROJECT_DIR/bin/console" doctrine:schema:create --dump-sql > "$ARCHIVE_DIR/baseline_schema.sql"
echo "Schema dumped to $ARCHIVE_DIR/baseline_schema.sql"

echo ""
echo "Step 2: Moving old migrations to archive..."

# List of migrations to archive (pre-August 2025)
MIGRATIONS_TO_ARCHIVE=(
    "Version20240521142916.php"
    "Version20240521143435.php"
    "Version20240521143813.php"
    "Version20240521152422.php"
    "Version20240521160612.php"
    "Version20240522134331.php"
    "Version20240522134958.php"
    "Version20240522135225.php"
    "Version20240524012149.php"
    "Version20240528001406.php"
    "Version20240528003956.php"
    "Version20240528133640.php"
    "Version20240528170336.php"
    "Version20240603134643.php"
    "Version20240620111925.php"
    "Version20240620112116.php"
    "Version20240620131206.php"
    "Version20240620230801.php"
    "Version20240702155755.php"
    "Version20240706124452.php"
    "Version20240706131718.php"
    "Version20240706133826.php"
    "Version20240706200741.php"
    "Version20240707235837.php"
    "Version20240708152159.php"
    "Version20240709233352.php"
    "Version20240722131335.php"
    "Version20240722164226.php"
    "Version20240722171832.php"
    "Version20240722174156.php"
    "Version20240722174309.php"
    "Version20241112193038.php"
    "Version20241123013644.php"
    "Version20241123173940.php"
    "Version20241123221915.php"
    "Version20241123224641.php"
    "Version20241123235445.php"
    "Version20250101070609.php"
    "Version20250101072151.php"
    "Version20250101155114.php"
    "Version20250101160040.php"
    "Version20250101160529.php"
    "Version20250101161038.php"
    "Version20250106230046.php"
)

for migration in "${MIGRATIONS_TO_ARCHIVE[@]}"; do
    if [ -f "$MIGRATIONS_DIR/$migration" ]; then
        mv "$MIGRATIONS_DIR/$migration" "$ARCHIVE_DIR/"
        echo "  Archived: $migration"
    fi
done

echo ""
echo "Step 3: The baseline migration should be created manually."
echo "The baseline migration file should:"
echo "  - Be named Version20250801000000.php"
echo "  - Contain the full schema from baseline_schema.sql"
echo "  - Have an empty down() method (or throw an exception)"
echo ""
echo "Step 4: Update doctrine_migration_versions table:"
echo "  DELETE FROM doctrine_migration_versions WHERE version LIKE '%Version2024%' OR version LIKE '%Version20250101%' OR version LIKE '%Version20250106%';"
echo "  INSERT INTO doctrine_migration_versions (version, executed_at, execution_time) VALUES ('DoctrineMigrations\\\\Version20250801000000', NOW(), 0);"
echo ""
echo "=== Squash preparation complete ==="
echo "Review the archived migrations in: $ARCHIVE_DIR"
echo "Then create the baseline migration and update the database table."
