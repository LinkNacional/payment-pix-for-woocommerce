#!/bin/bash
if ! command -v wp &> /dev/null; then
    echo '{"error": "WP-CLI não encontrado. O VS Code foi aberto via Local WP Site Shell?"}'
    exit 1
fi
wp "$@" --format=json --skip-plugins=false --skip-themes=true --quiet
