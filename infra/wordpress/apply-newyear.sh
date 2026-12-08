#!/usr/bin/env bash
# Install only the campaign presentation overlay from the tested GHCR artifact.
set -euo pipefail
mode="${1:---check}"
[[ "$mode" == --check || "$mode" == --apply ]]
release=$(realpath "${2:-/srv/linka/newyear/current}")
[[ "$EUID" == 0 && "$release" == /srv/linka/newyear/releases/* ]]
cd "$release"
exec 9>/run/lock/linka-newyear-release.lock
flock -n 9
sha256sum --strict --check SHA256SUMS
mapfile -t files < <(awk '{print $2}' SHA256SUMS | sort)
for file in "${files[@]}"; do
  case "$file" in mu-plugins/linka-newyear.php|mu-plugins/linka-newyear/*) ;; *) exit 1 ;; esac
  [[ "$file" != *'..'* && -f "$file" && ! -L "$file" ]]
  desired=$(sha256sum "$file" | cut -d' ' -f1)
  current=$(docker exec linka-wordpress-vm sh -ec 'if test -f "$1"; then sha256sum "$1" | cut -d" " -f1; else echo absent; fi' sh "/var/www/html/wp-content/$file")
  if [[ "$current" != absent && "$current" != "$desired" ]]; then
    [[ -f /srv/linka/newyear/current/SHA256SUMS ]]
    grep -Fqx "$current  $file" /srv/linka/newyear/current/SHA256SUMS
  fi
  case "$file" in *.php) docker exec -i linka-wordpress-vm php -l < "$file" >/dev/null ;; esac
done
if [[ "$mode" == --check ]]; then
  echo 'Newyear file checks passed'
  exit
fi
# Versioned static resources first, then shared PHP before its callers.
install_order=()
for file in "${files[@]}"; do
  case "$file" in *.php) ;; *) install_order+=("$file") ;; esac
done
install_order+=(mu-plugins/linka-newyear/core.php)
for file in "${files[@]}"; do
  case "$file" in
    mu-plugins/linka-newyear.php|mu-plugins/linka-newyear/core.php) ;;
    *.php) install_order+=("$file") ;;
  esac
done
install_order+=(mu-plugins/linka-newyear.php)
for file in "${install_order[@]}"; do
  docker exec -i linka-wordpress-vm sh -ec '
    mkdir -p "$(dirname "$1")"
    temp=$(mktemp "$1.pending.XXXXXX")
    trap '\''rm -f "$temp"'\'' EXIT
    cat > "$temp"
    chmod 644 "$temp"
    mv -f "$temp" "$1"
  ' sh "/var/www/html/wp-content/$file" < "$file"
done
echo 'Newyear presentation installed'
