#!/bin/sh
set -u

script_dir="$(cd "$(dirname "$0")" && pwd)" || exit 1
project_dir="$(dirname "$script_dir")"
container="${PORTFOLIO_CONTAINER:-maengdok_portfolio_back}"
log_dir="${RETENTION_LOG_DIR:-${HOME}/logs/portfolio-back}"
log_file="${log_dir}/retention.log"
lock_file="${log_dir}/retention.lock"
max_lines="${RETENTION_LOG_LINES:-2000}"
lock_exit=75
dry_run=""
status=0

if [ "${1:-}" = "--dry-run" ]; then
    dry_run="--dry-run"
fi

stamp() {
    date -u +%Y-%m-%dT%H:%M:%SZ
}

cd "$project_dir" || exit 1
mkdir -p "$log_dir" || exit 1

exec 9>"$lock_file"
if ! flock -n 9; then
    printf '%s locked exit=%s\n' "$(stamp)" "$lock_exit" >> "$log_file"
    printf 'retention: another run is in progress, exit=%s\n' "$lock_exit" >&2
    exit "$lock_exit"
fi

for command in app:quote:purge app:access-token:purge app:messenger:purge-failed; do
    if [ -n "$dry_run" ] && [ "$command" = "app:access-token:purge" ]; then
        continue
    fi

    output="$(docker exec "$container" php bin/console "$command" --no-interaction ${dry_run:+"$dry_run"} 2>&1)"
    code=$?
    counts="$(printf '%s\n' "$output" | grep -E '^ *\[OK\] ' | grep -oE '[0-9]+' | tr '\n' ' ' | sed 's/ $//')"
    printf '%s %s%s exit=%s counts=%s\n' "$(stamp)" "$command" "${dry_run:+ $dry_run}" "$code" "$counts" >> "$log_file"
    if [ "$code" -ne 0 ]; then
        status=1
        printf 'retention: %s failed, exit=%s\n' "$command" "$code" >&2
    fi
done

tail -n "$max_lines" "$log_file" > "${log_file}.tmp" && mv "${log_file}.tmp" "$log_file"

exit "$status"
