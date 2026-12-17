#!/usr/bin/env bash
# Applies only the donation CSV plugin, without touching payment or analytics overlays.
set -euo pipefail

mode=apply
if [[ "${1:-}" == "--check" ]]; then
  mode=check
  shift
fi
release="$(readlink -f "${1:-/srv/linka/donation-email-export/current}")"
case "$release" in
  /srv/linka/donation-email-export/releases/*) ;;
  *) printf 'Invalid donation export release directory\n' >&2; exit 1 ;;
esac
[[ "$EUID" == 0 && -d "$release" ]]
file=linka-nko-donations-export.php
cd "$release"
sha256sum --check SHA256SUMS
[[ -f "mu-plugins/$file" ]]
if [[ "$mode" == apply ]]; then
  curl --fail --silent --show-error --output /dev/null --max-time 3 \
    --retry 30 --retry-all-errors --retry-delay 1 --retry-max-time 60 \
    http://127.0.0.1:8090/healthz.php
fi
[[ "$(docker inspect --format '{{.State.Running}}' linka-wordpress-vm)" == true ]]
exec 9>/run/lock/linka-donation-email-export.lock
flock -n 9 || { printf 'Another export deployment is running\n' >&2; exit 1; }
target="$(sha256sum "mu-plugins/$file" | cut -d ' ' -f 1)"
current="$(docker exec linka-wordpress-vm sh -ec '
  path=/var/www/html/wp-content/mu-plugins/$1
  if [ -e "$path" ]; then sha256sum "$path" | cut -d " " -f 1; else printf "absent\n"; fi
' sh "$file")"
[[ "$current" == "$(cat BASE_EXPORT_SHA256)" || "$current" == "$target" ]] || {
  printf 'Export plugin changed outside this release; refusing to overwrite\n' >&2
  exit 1
}
if [[ "$mode" == check ]]; then
  printf 'Donation export dry-run passed; only %s will be applied\n' "$file"
  exit 0
fi
stage="/tmp/linka-donation-email-export-$$.php"
docker cp "mu-plugins/$file" "linka-wordpress-vm:$stage"
docker exec linka-wordpress-vm php -l "$stage"
docker exec linka-wordpress-vm sh -ec '
  source=$1 target=/var/www/html/wp-content/mu-plugins/$2
  pending=$(mktemp "$target.pending.XXXXXX")
  cp "$source" "$pending"
  chown www-data:www-data "$pending"
  chmod 644 "$pending"
  mv -f "$pending" "$target"
' sh "$stage" "$file"
actual="$(docker exec linka-wordpress-vm sha256sum "/var/www/html/wp-content/mu-plugins/$file" | cut -d ' ' -f 1)"
[[ "$actual" == "$target" ]]
printf 'Donation export plugin applied and checksum verified: %s\n' "${release##*/}"
