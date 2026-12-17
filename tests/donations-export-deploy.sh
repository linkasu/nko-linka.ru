#!/usr/bin/env bash
# Run only in the isolated CI/check container; all Docker calls below are mocked.
set -euo pipefail
[[ "${LINKA_EXPORT_DEPLOY_TEST:-}" == 1 && "$EUID" == 0 ]]
root="$PWD"
release="/srv/linka/donation-email-export/releases/test-$$"
mkdir -p "$release/mu-plugins" "$release/bin" /run/lock /var/www/html/wp-content/mu-plugins
cp wp-content/mu-plugins/linka-nko-donations-export.php "$release/mu-plugins/"
(
  cd "$release"
  sha256sum mu-plugins/linka-nko-donations-export.php > SHA256SUMS
)
printf 'absent\n' > "$release/BASE_EXPORT_SHA256"
cat > "$release/bin/docker" <<'MOCK'
#!/usr/bin/env bash
set -euo pipefail
case "$1" in
  inspect) printf 'true\n' ;;
  exec)
    shift 2
    if [[ "$1" == sh && "$3" == *'if [ -e "$path" ]'* ]]; then
      printf '%s\n' "$MOCK_CURRENT"
    else
      "$@"
    fi
    ;;
  cp)
    [[ "$3" == linka-wordpress-vm:/tmp/linka-donation-email-export-*.php ]]
    cp "$2" "${3#linka-wordpress-vm:}"
    printf 'cp\n' >> "$MOCK_LOG"
    ;;
  *) printf 'Unexpected write: %s\n' "$*" >> "$MOCK_LOG"; exit 1 ;;
esac
MOCK
chmod +x "$release/bin/docker"
printf '#!/bin/sh\nexit 0\n' > "$release/bin/curl"
chmod +x "$release/bin/curl"
export PATH="$release/bin:$PATH" MOCK_CURRENT=absent MOCK_LOG="$release/writes"
bash "$root/infra/wordpress/apply-donations-export.sh" --check "$release"
[[ ! -e "$MOCK_LOG" ]]
export MOCK_CURRENT=unexpected-live-checksum
if bash "$root/infra/wordpress/apply-donations-export.sh" --check "$release"; then
  printf 'Installer accepted an unexpected existing plugin\n' >&2
  exit 1
fi
export MOCK_CURRENT="$(cut -d ' ' -f 1 "$release/SHA256SUMS")"
bash "$root/infra/wordpress/apply-donations-export.sh" --check "$release"
export MOCK_CURRENT=absent
bash "$root/infra/wordpress/apply-donations-export.sh" "$release"
cmp "$release/mu-plugins/linka-nko-donations-export.php" /var/www/html/wp-content/mu-plugins/linka-nko-donations-export.php
[[ "$(stat -c '%a:%U' /var/www/html/wp-content/mu-plugins/linka-nko-donations-export.php)" == '644:www-data' ]]
[[ "$(cat "$MOCK_LOG")" == cp ]]
printf 'tampered\n' >> "$release/mu-plugins/linka-nko-donations-export.php"
if bash "$root/infra/wordpress/apply-donations-export.sh" --check "$release"; then
  printf 'Installer accepted a tampered release\n' >&2
  exit 1
fi
[[ "$(cat "$MOCK_LOG")" == cp ]]
printf 'donations-export-deploy: ok\n'
