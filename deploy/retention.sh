#!/bin/sh
set -u

project_dir="${PORTFOLIO_DIR:-/opt/portfolio-back}"
log_file="${RETENTION_LOG:-/var/log/portfolio-back/retention.log}"
status=0

cd "$project_dir" || exit 1
mkdir -p "$(dirname "$log_file")"

for command in app:quote:purge app:access-token:purge app:messenger:purge-failed; do
    output="$(docker compose -f docker-compose.prod.yaml exec -T portfolio_back php bin/console "$command" --no-interaction 2>&1)"
    code=$?
    printf '%s %s exit=%s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$command" "$code" >> "$log_file"
    printf '%s\n' "$output" | grep -E '[0-9]' | sed 's/^[[:space:]]*//' >> "$log_file"
    if [ "$code" -ne 0 ]; then
        status=1
    fi
done

exit "$status"
