#!/usr/bin/env bash
# Install only the public layout. The campaigns release owns header.php and style.css.
set -euo pipefail
mode=${1:---check}
case "$mode" in --check|--apply) ;; *) exit 2 ;; esac
cd "${2:-/srv/linka/public-theme/current}"
exec 9>/run/lock/linka-public-theme.lock
flock -w 60 9
container=linka-wordpress-vm
theme=/var/www/html/wp-content/themes/linka-nko
files=(assets/linka-logo.svg assets/public-layout.css assets/linka-type-demo.png functions.php footer.php page.php index.php front-page.php)
sha256sum --strict -c SHA256SUMS
for ((i=0; i<60; i++)); do
  if docker exec "$container" test -f "$theme/functions.php"; then break; fi
  sleep 1
done

for file in "${files[@]}"; do
  desired=$(sha256sum "$file" | cut -d' ' -f1)
  current=$(docker exec "$container" sh -ec '
    if test -f "$1"; then sha256sum "$1" | cut -d" " -f1; else echo absent; fi
  ' sh "$theme/$file")
  if [[ "$current" != "$desired" ]] && ! grep -Fxq "$current  $file" FROM-SHA256SUMS; then
    echo "Unexpected live version: $file" >&2
    exit 1
  fi
done
if [[ "$mode" == --check ]]; then exit 0; fi
for file in "${files[@]}"; do
  desired=$(sha256sum "$file" | cut -d' ' -f1)
  docker exec -i "$container" sh -ec '
    target=$1
    if test -f "$target" && test "$(sha256sum "$target" | cut -d" " -f1)" = "$2"; then
      cat >/dev/null
      exit 0
    fi
    mkdir -p "$(dirname "$target")"
    temp=$(mktemp "$(dirname "$target")/.public-layout.XXXXXXXX")
    trap '\''test ! -f "$temp" || unlink "$temp"'\'' EXIT
    cat > "$temp"
    echo "$2  $temp" | sha256sum -c - >/dev/null
    case "$target" in *.php) php -l "$temp" >/dev/null ;; esac
    chmod 644 "$temp"
    mv -T "$temp" "$target"
  ' sh "$theme/$file" "$desired" < "$file"
done
