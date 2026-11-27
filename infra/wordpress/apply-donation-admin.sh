#!/usr/bin/env bash
# Applies only the reviewed donation admin overlay; never starts WordPress or a payment runner.
set -euo pipefail

mode=apply
if [[ "${1:-}" == "--check" ]]; then
  mode=check
  shift
fi
release="$(readlink -f "${1:-/srv/linka/donation-analytics/current}")"
case "$release" in
  /srv/linka/donation-analytics/releases/*) ;;
  *) printf 'Invalid donation admin release directory\n' >&2; exit 1 ;;
esac
[[ "$EUID" == 0 && -d "$release" ]] || { printf 'Root and a staged release are required\n' >&2; exit 1; }

files=(
  linka-nko-donations-admin/chart.umd.min.js
  linka-nko-donations-admin/LICENSE.chartjs
  linka-nko-donations-admin/admin.css
  linka-nko-donations-admin/admin.js
  linka-nko-donations-admin.php
  linka-nko-donations.php
)
cd "$release"
sha256sum --check SHA256SUMS
for file in "${files[@]}"; do
  [[ -f "mu-plugins/$file" ]] || { printf 'Missing release file: %s\n' "$file" >&2; exit 1; }
done
# A restart must finish initializing its WordPress volume before applying the overlay.
if [[ "$mode" == apply ]]; then
  curl --fail --silent --show-error --output /dev/null --max-time 3 \
    --retry 30 --retry-all-errors --retry-delay 1 --retry-max-time 60 \
    http://127.0.0.1:8090/healthz.php
fi
[[ "$(docker inspect --format '{{.State.Running}}' linka-wordpress-vm)" == true ]]
if [[ "$mode" == apply ]]; then
  exec 9>/run/lock/linka-donation-admin.lock
  flock -n 9 || { printf 'Another donation admin deployment is running\n' >&2; exit 1; }
fi
# Do not overwrite a later unrelated change to the payment plugin.
current="$(docker exec linka-wordpress-vm sha256sum /var/www/html/wp-content/mu-plugins/linka-nko-donations.php | cut -d ' ' -f 1)"
target="$(sha256sum mu-plugins/linka-nko-donations.php | cut -d ' ' -f 1)"
base="$(cat BASE_DONATIONS_SHA256)"
[[ "$current" == "$base" || "$current" == "$target" ]] || {
  printf 'Donation plugin changed outside this release; refusing to overwrite\n' >&2
  exit 1
}
if [[ "$mode" == check ]]; then
  printf 'Donation admin dry-run passed; only the six allowlisted files will be applied\n'
  exit 0
fi

stage="/tmp/linka-donation-admin-$$"
docker exec linka-wordpress-vm mkdir -m 700 "$stage"
docker cp "$release/mu-plugins/." "linka-wordpress-vm:$stage/"
for php in linka-nko-donations-admin.php linka-nko-donations.php; do
  docker exec linka-wordpress-vm php -l "$stage/$php"
done
for file in "${files[@]}"; do
  docker exec linka-wordpress-vm sh -ec '
    source=$1 target=/var/www/html/wp-content/mu-plugins/$2
    mkdir -p "$(dirname "$target")"
    pending=$(mktemp "$target.pending.XXXXXX")
    cp "$source" "$pending"
    chown www-data:www-data "$pending"
    chmod 644 "$pending"
    mv -f "$pending" "$target"
  ' sh "$stage/$file" "$file"
done
for file in "${files[@]}"; do
  expected="$(sha256sum "mu-plugins/$file" | cut -d ' ' -f 1)"
  actual="$(docker exec linka-wordpress-vm sha256sum "/var/www/html/wp-content/mu-plugins/$file" | cut -d ' ' -f 1)"
  [[ "$actual" == "$expected" ]]
done
printf 'Donation admin overlay applied and checksums verified: %s\n' "${release##*/}"
