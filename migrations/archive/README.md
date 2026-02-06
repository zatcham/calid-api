# Archived Migrations

This directory contains migrations that have been squashed into baseline migrations.

## Migration Squash History

### Squash Date: [PENDING]
- Cutoff: Migrations before August 2025
- Migrations archived: 44 files (Version20240521142916 through Version20250106230046)
- Baseline created: Version20250801Baseline.php

## To Execute the Squash

**WARNING: This operation modifies database state. Back up your database first!**

1. Ensure all environments have run all migrations up to the cutoff point
2. Run the squash script: `./bin/squash-migrations.sh`
3. Update deployment scripts to use the new baseline
4. After confirming all environments work, delete the archived migrations

## Files in Archive

After squashing, the following migrations will be moved here:
- Version20240521142916.php through Version20250106230046.php
