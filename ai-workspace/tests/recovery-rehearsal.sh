#!/usr/bin/env bash
# Recovery rehearsal: only disposable local WordPress and the isolated CI database.
set -euo pipefail
: "${RUNNER_TEMP:?}" "${PLA_TEST_WP_PATH:?}" "${PLA_CI_MARIADB_CONTAINER:?}"
[[ "${GITHUB_ACTIONS:-}" == true && "${PLA_TEST_BASE:-}" == http://127.0.0.1:3000/ ]]
root="$(mktemp -d "$RUNNER_TEMP/pla-recovery.XXXXXXXX")"
trap 'rm -rf -- "$root"' EXIT
wp="$root/wp"
cp -a "$PLA_TEST_WP_PATH" "$wp"
# Replace symlinks with real copies so fault injection cannot modify checked-out code.
for pair in plugins/projifylab-core themes/projifylab; do
    target="$wp/wp-content/$pair"
    rm -f -- "$target"
    cp -a "ai-workspace/wp-content/$pair" "$target"
    [[ ! -L "$target" ]]
done
sed -i "s/'wp_'/'pla_recovery_'/" "$wp/wp-config.php"
grep -Fq "\$table_prefix = 'pla_recovery_';" "$wp/wp-config.php"
export PLA_TEST_WP_PATH="$wp"
php ai-workspace/tests/bootstrap.php
php ai-workspace/tests/recovery-probe.php seed
# Use a backup independent of the plugin, never read or upload a real customer database.
db() { docker exec "$PLA_CI_MARIADB_CONTAINER" mariadb -upla_integration -ptest-db-only -N pla_integration "$@"; }
mapfile -t tables < <(db -e "SHOW TABLES" | grep -E '^pla_recovery_[a-zA-Z0-9_]+$')
[[ "${#tables[@]}" -ge 12 ]]
docker exec "$PLA_CI_MARIADB_CONTAINER" mariadb-dump -upla_integration -ptest-db-only --single-transaction --skip-lock-tables pla_integration "${tables[@]}" > "$root/backup.sql"
test -s "$root/backup.sql"
tar -czf "$root/code.tar.gz" -C "$wp/wp-content" plugins/projifylab-core themes/projifylab
(cd "$root" && sha256sum backup.sql code.tar.gz > checksums && sha256sum -c checksums)
# Inject a deliberately broken plugin in the copy and change a test record using DB directly.
printf '%s\n' '<?php function broken_syntax( {' > "$wp/wp-content/plugins/projifylab-core/projifylab-core.php"
db -e "UPDATE pla_recovery_pla_nodes SET title='Fault injection' WHERE title='Recovery fixture original'"
[[ "$(db -e "SELECT COUNT(*) FROM pla_recovery_pla_nodes WHERE title='Fault injection'")" == 1 ]]
if php ai-workspace/tests/recovery-probe.php check > "$root/fault.log" 2>&1; then
    echo 'Fault injection should prevent the smoke test from passing' >&2
    exit 1
fi
# Restore without loading WordPress or the broken plugin.
(cd "$root" && sha256sum -c checksums)
rm -rf -- "$wp/wp-content/plugins/projifylab-core" "$wp/wp-content/themes/projifylab"
tar -xzf "$root/code.tar.gz" -C "$wp/wp-content"
docker exec -i "$PLA_CI_MARIADB_CONTAINER" mariadb -upla_integration -ptest-db-only pla_integration < "$root/backup.sql"
php ai-workspace/tests/recovery-probe.php check
echo 'PASS PLA-012 independent code and database rollback after deliberately broken plugin'
