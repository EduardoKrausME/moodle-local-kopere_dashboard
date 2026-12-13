#!/usr/bin/env bash
set -euo pipefail
php -r 'define("CLI_SCRIPT", true); require $argv[1] . "/config.php"; require $argv[2];' -- "$@"
