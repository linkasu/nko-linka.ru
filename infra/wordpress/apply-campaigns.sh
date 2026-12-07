#!/usr/bin/env bash
# Root-owned release extracted from the tested GHCR image. Never replaces WordPress or its theme.
set -euo pipefail
mode="${1:---apply}"
[[ "$mode" == --apply || "$mode" == --check ]]
release=$(realpath "${2:-/srv/linka/campaigns/current}")
[[ "$EUID" == 0 && "$release" == /srv/linka/campaigns/releases/* ]]
cd "$release"
exec 9>/run/lock/linka-campaigns-release.lock
flock -n 9
sha256sum --strict --check SHA256SUMS
container=linka-wordpress-vm
root=/var/www/html/wp-content
files=(
  mu-plugins/linka-nko-campaigns/*.php
  mu-plugins/linka-nko-campaigns/*.js
  mu-plugins/linka-nko-campaigns/public.css
  themes/linka-nko/single-linka_campaign.php
  themes/linka-nko/style.css
  themes/linka-nko/header.php
  mu-plugins/linka-nko-donations.php
  mu-plugins/linka-nko-campaigns.php
  mu-plugins/linka-nko-donations-admin.php
)
for file in "${files[@]}"; do
  [[ -f "$file" && ! -L "$file" ]]
  desired=$(sha256sum "$file" | cut -d' ' -f1)
  grep -Fqx "$desired  $file" SHA256SUMS
  case "$file" in *.php) docker exec -i "$container" php -l < "$file" >/dev/null;; esac
  current=$(docker exec "$container" sh -ec 'if test -f "$1"; then sha256sum "$1" | cut -d" " -f1; else echo absent; fi' sh "$root/$file")
  # A verified file from the currently selected release is safe to upgrade.
  if [[ -f /srv/linka/campaigns/current/SHA256SUMS ]] && grep -Fqx "$current  $file" /srv/linka/campaigns/current/SHA256SUMS; then
    continue
  fi
  # The first campaign release is also a valid starting point for the offer update.
  if [[ "$file" == mu-plugins/linka-nko-donations.php && "$current" == 46dc64e70786f937f0cc51bc2278b64a1cd3f069e32a022b8bfdbe0d98e0bcd6 ]]; then
    continue
  fi
  case "$file" in
    mu-plugins/linka-nko-donations.php)       prior=7d637de8ac3266bc101886d078bd210c0f70c1d5bdbec4fb268c2aba36e35b43 ;;
    mu-plugins/linka-nko-donations-admin.php) prior=c5136f119c12c847b1d008231d0c1ee87b17a6cf3d443c90eb0e179a0e456ba9 ;;
    themes/linka-nko/style.css) prior=11e679d613ce7364674453feee896410009eb854a0e463c80a963bca3c28d54b ;;
    themes/linka-nko/header.php) prior=5f4720f0b952c419c7f0bcd3e4ea027e292771c70114bd055661563d54970a63 ;;
    *) prior=absent ;;
  esac
  [[ "$current" == "$prior" || "$current" == "$desired" ]] || {
    echo "Unexpected live version: $file" >&2; exit 1;
  }
done
if [[ "$mode" == --check ]]; then
  echo 'Campaign file checks passed'
  exit
fi
for file in "${files[@]}"; do
  # Stage beside the target; a PHP process sees either the old or the complete new file.
  docker exec -i "$container" sh -ec '
    mkdir -p "$(dirname "$1")"
    temp=$(mktemp "$1.pending.XXXXXX")
    trap '\''rm -f "$temp"'\'' EXIT
    cat > "$temp"
    echo "$2  $temp" | sha256sum -c - >/dev/null
    chmod 644 "$temp"
    mv -f "$temp" "$1"
  ' sh "$root/$file" "$(sha256sum "$file" | cut -d' ' -f1)" < "$file"
done
echo 'Campaign files installed'
