#!/bin/bash
#
# Add declare(strict_types=1) to PHP files that don't have it
#
# Usage: ./bin/add-strict-types.sh [directory]
#

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="$(dirname "$SCRIPT_DIR")"
TARGET_DIR="${1:-$PROJECT_DIR/src}"

echo "Adding strict_types to PHP files in: $TARGET_DIR"
echo ""

count=0
while IFS= read -r file; do
    if [ -f "$file" ]; then
        # Check if file starts with <?php
        if head -1 "$file" | grep -q "<?php"; then
            # Add declare(strict_types=1) after <?php
            sed -i '' 's/^<?php$/<?php\n\ndeclare(strict_types=1);/' "$file"
            echo "Updated: $file"
            ((count++))
        fi
    fi
done < <(find "$TARGET_DIR" -name "*.php" -exec grep -L "declare(strict_types=1)" {} \; 2>/dev/null)

echo ""
echo "Updated $count files."
