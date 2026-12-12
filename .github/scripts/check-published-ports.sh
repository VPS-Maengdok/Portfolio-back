#!/usr/bin/env bash
set -euo pipefail

file="${COMPOSE_FILE_PATH:-docker-compose.prod.yaml}"
traefik="${TRAEFIK_SERVICE:-traefik}"

[ -f "$file" ] || { echo "Compose file not found: $file" >&2; exit 2; }

tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
cp "$file" "$tmp/compose.yaml"
: > "$tmp/.env"

read -r -a extra <<< "${DUMMY_ENV:-}"
rc=0
json="$(cd "$tmp" && env IMAGE_TAG=sha-0000000 ${extra[@]+"${extra[@]}"} \
  docker compose -f compose.yaml --profile '*' config --format json 2> "$tmp/config.err")" || rc=$?
if [ "$rc" -ne 0 ]; then
  echo "docker compose config failed for $file (exit $rc):" >&2
  if [ -s "$tmp/config.err" ]; then
    cat "$tmp/config.err" >&2
  else
    echo "(docker compose printed no error message)" >&2
  fi
  exit 2
fi
if [ -z "$json" ]; then
  echo "docker compose config printed nothing for $file: cannot check the ports." >&2
  exit 2
fi

rows="$(jq -r '.services | to_entries[] | .key as $s
  | ((if .value.network_mode == "host" then [[$s, "network_mode_host", "-", "-", "-"]] else [] end)
    + [.value.ports[]? | [$s, ((.host_ip // "") | if . == "" then "-" else . end),
                          ((.published // "-") | tostring), ((.target // "-") | tostring),
                          (.protocol // "tcp")]])
  | .[] | @tsv' <<< "$json")"

checked=0
failures=0
while IFS=$'\t' read -r svc ip pub target proto; do
  [ -n "$svc" ] || continue
  if [ "$ip" = network_mode_host ]; then
    echo "FAIL $svc: network_mode host"
    failures=$((failures + 1))
    continue
  fi
  checked=$((checked + 1))
  [ "$ip" != - ] || ip=""
  [ "$pub" != - ] || pub=random
  desc="$svc: ${ip:-all interfaces}:$pub -> $target/$proto"
  if [ "$svc" = "$traefik" ] && { [ "$pub" = 80 ] || [ "$pub" = 443 ]; }; then
    echo "OK $desc (Traefik)"
  elif [ "$ip" = 127.0.0.1 ] || [ "$ip" = ::1 ]; then
    echo "OK $desc"
  else
    echo "FAIL $desc"
    failures=$((failures + 1))
  fi
done <<< "$rows"

echo "$checked published ports checked, $failures failures"
[ "$failures" -eq 0 ]
