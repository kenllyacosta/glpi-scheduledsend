#!/usr/bin/env bash
# Only the isolated ASOTECH lab. Never run on production.
set -Eeuo pipefail
umask 077
[[ $UID = 0 && $# = 2 ]] || { echo "Usage: sudo bash $0 /absolute/path/scheduledsend-1.2.0-rc.1.tar.gz /absolute/path/scheduledsend-1.2.0-rc.1.sha256"; exit 1; }
[[ $(hostname -s) = asotech-glpi-lab ]] || { echo 'Wrong host'; exit 1; }
exec 9>/run/lock/scheduledsend-qa-120-upgrade.lock
flock -n 9 || { echo "Otra actualizacion de LAB activa"; exit 1; }
GLPI=/var/www/glpi
DB=glpi_lab
VERSION=1.2.0-rc.1
ARCHIVE=$(realpath "$1")
CHECKSUM=$(realpath "$2")
[[ $(basename "$ARCHIVE") = "scheduledsend-$VERSION.tar.gz" && $(basename "$CHECKSUM") = "scheduledsend-$VERSION.sha256" ]]
EVIDENCE=$(mktemp -d /root/scheduledsend-qa-120.XXXXXX)
exec > >(tee -a "$EVIDENCE/ejecucion.log") 2>&1
RESULT="$EVIDENCE/resultados.tsv"
printf 'prueba\tresultado\tdetalle\n' > "$RESULT"
phase=PRECHECK
completed=0
stage=
record() { printf '%s\t%s\t%s\n' "$1" "$2" "$3" | tee -a "$RESULT"; }
finish() {
    rc=$?
    trap - EXIT
    if (( completed == 0 )); then
        record "$phase" FAIL 'No reactivar cron ni reintentar; revisar evidencia y conservar runtime y respaldo.'
        (( rc != 0 )) || rc=1
    fi
    if [[ -n $stage ]]; then
        echo "Stage retenido: $stage"
    fi
    (cd "$EVIDENCE"; find . -type f ! -name SHA256SUMS ! -name ejecucion.log -print0 | sort -z | xargs -0 sha256sum > SHA256SUMS; sha256sum -c SHA256SUMS)
    echo "Evidencias: $EVIDENCE"
    exit "$rc"
}
trap finish EXIT
console() { (cd "$GLPI"; sudo -u www-data php bin/console "$@"); }
sql() { mariadb --batch --raw "$DB" "$@"; }
dump_data() {
    mariadb-dump --single-transaction --skip-lock-tables --tz-utc --no-create-info --skip-triggers \
        --skip-comments --skip-extended-insert --order-by-primary "$DB" \
        glpi_plugin_scheduledsend_messages glpi_plugin_scheduledsend_events \
        glpi_plugin_scheduledsend_entitysettings | awk '/^INSERT INTO /'
}
snapshot_settings() {
    sql -e "SELECT profiles_id,name,rights FROM glpi_profilerights WHERE name='plugin_scheduledsend' ORDER BY profiles_id;
    SELECT id,itemtype,name,state,mode,frequency,param,hourmin,hourmax,lastrun,next_run,error_count FROM glpi_crontasks WHERE name='scheduledsendpublish';"
}
columns() {
    sql -e "SELECT TABLE_NAME,COLUMN_NAME,DATA_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('glpi_plugin_scheduledsend_messages','glpi_plugin_scheduledsend_events')
    AND COLUMN_NAME IN ('due_utc','created_utc','updated_utc','published_utc','reviewed_utc','next_attempt_utc','at_utc')
    ORDER BY TABLE_NAME,COLUMN_NAME;"
}
native_detector() {
    (cd "$GLPI"; sudo -u www-data php -r '
require "vendor/autoload.php";
$GLOBALS["kernel"] = new \Glpi\Kernel\Kernel();
$GLOBALS["kernel"]->boot();
global $DB;
$tables = [];
foreach ($DB->getTzIncompatibleTables(false) as $row) {
    $tables[] = $row["TABLE_NAME"];
}
sort($tables);
echo json_encode($tables, JSON_THROW_ON_ERROR), PHP_EOL;
')
}
check_isolation() {
    [[ $(systemctl is-active cron || true) = inactive ]]
    if pgrep -af '[p]hp.*(front/cron.php|task:run|scheduledsendpublish)' > "$EVIDENCE/active-workers.txt"; then
        echo "Worker activo; abortar." >&2
        return 1
    fi
    [[ $(sql -N -e "SELECT COUNT(*) FROM glpi_plugin_scheduledsend_messages WHERE state IN ('pending','processing','retry_wait','failed')") = 0 ]]
    [[ $(sql -N -e "SELECT COUNT(*) FROM glpi_queuednotifications WHERE is_deleted=0 AND sent_time IS NULL") = 0 ]]
}
for service in apache2 mariadb; do systemctl is-active "$service"; done | tee "$EVIDENCE/services-before.txt"
check_isolation
identity=$(cd "$GLPI"; sudo -u www-data php -r 'require "vendor/autoload.php"; $GLOBALS["kernel"] = new \Glpi\Kernel\Kernel(); $GLOBALS["kernel"]->boot(); global $DB; echo $DB->doQuery("SELECT DATABASE() AS db")->fetch_assoc()["db"];')
[[ $identity = "$DB" ]]
BASELINE=$(sql -N -e "SELECT version FROM glpi_plugins WHERE directory='scheduledsend' AND state=1")
[[ $BASELINE = 1.1.2 || $BASELINE = 1.1.2-rc.1 ]]
echo "Baseline: $BASELINE"
[[ $(sql -N -e "SELECT COUNT(*) FROM glpi_configs WHERE context='core' AND name='url_base' AND (value='http://localhost' OR value='http://192.168.160.143' OR value='http://192.168.160.143/')") = 1 ]]
[[ $(sql -N -e "SELECT COUNT(*) FROM glpi_configs WHERE context='core' AND ((name='smtp_host' AND value='127.0.0.1') OR (name='smtp_port' AND value='1025'))") = 2 ]]
curl -fsS http://127.0.0.1:8025/api/v1/messages > "$EVIDENCE/mail-before.json"
[[ -f "$GLPI/plugins/scheduledsend/setup.php" && ! -L "$GLPI/plugins/scheduledsend" && ! -e "$GLPI/marketplace/scheduledsend" ]]
(cd "$GLPI/plugins/scheduledsend"; sha256sum -c RUNTIME-SHA256SUMS) > "$EVIDENCE/runtime-before.txt"
grep -Fx "const PLUGIN_SCHEDULEDSEND_VERSION = '$BASELINE';" "$GLPI/plugins/scheduledsend/setup.php"
# The expected digest comes from the same verified Actions artifact.
expected=$(awk -v n="$(basename "$ARCHIVE")" '$2==n {print $1}' "$CHECKSUM")
[[ $expected =~ ^[a-f0-9]{64}$ ]]
printf '%s  %s\n' "$expected" "$ARCHIVE" | sha256sum -c -
# Candidate artifacts have safe paths and exact manifests; refuse links and unusual entries.
python3 - "$ARCHIVE" <<'PY'
import sys, tarfile, pathlib
with tarfile.open(sys.argv[1], 'r:gz') as t:
    for item in t:
        p = pathlib.PurePosixPath(item.name)
        assert p.parts and p.parts[0] == 'scheduledsend' and '..' not in p.parts and not p.is_absolute()
        assert item.isfile() or item.isdir()
PY
stage=$(mktemp -d /root/scheduledsend-stage-120.XXXXXX)
tar -xzf "$ARCHIVE" -C "$stage" --no-same-owner --no-same-permissions
(cd "$stage/scheduledsend"; sha256sum -c RUNTIME-SHA256SUMS) > "$EVIDENCE/runtime-candidate.txt"
cp "$stage/scheduledsend/RUNTIME-SHA256SUMS" "$EVIDENCE/RC-RUNTIME-SHA256SUMS"
grep -Fx "const PLUGIN_SCHEDULEDSEND_VERSION = '$VERSION';" "$stage/scheduledsend/setup.php"
find "$stage/scheduledsend" -type f -name '*.php' -print0 | xargs -0 -n1 php -l > "$EVIDENCE/lint.txt"
[[ -f "$stage/scheduledsend/public/js/schedule.js" ]]
record PRECHECK PASS 'Host/base exactos, 1.1.2 o RC activa, cron aislado, sin cola entregable y candidato verificado.'
phase=BACKUP
echo "Confirme LAB aislado de usuarios externos, snapshot y Mailpit sin relay/forward."
read -r -p "Escriba QA-LAB para continuar: " confirm
[[ $confirm = QA-LAB ]]
mariadb-dump --single-transaction --routines --events --triggers --tz-utc "$DB" | gzip > "$EVIDENCE/glpi_lab.sql.gz"
tar -czf "$EVIDENCE/runtime-previous.tar.gz" -C "$GLPI/plugins" scheduledsend
gzip -t "$EVIDENCE/glpi_lab.sql.gz"
tar -tzf "$EVIDENCE/runtime-previous.tar.gz" > "$EVIDENCE/backup-runtime-files.txt"
(cd "$EVIDENCE"; sha256sum glpi_lab.sql.gz runtime-previous.tar.gz > backups.sha256; sha256sum -c backups.sha256)
dump_data | sha256sum > "$EVIDENCE/before-data.sha256"
columns > "$EVIDENCE/before-columns.tsv"
native_detector > "$EVIDENCE/before-native-detector.json"
[[ $(awk -F '\t' 'NR>1 && $3=="timestamp"{n++} END{print n+0}' "$EVIDENCE/before-columns.tsv") = 7 ]]
snapshot_settings > "$EVIDENCE/before-settings.tsv"
record BACKUP PASS 'Respaldo de base y runtime; digests de datos y configuracion.'
phase=UPGRADE
check_isolation
console plugin:deactivate scheduledsend
[[ $(sql -N -e "SELECT state FROM glpi_plugins WHERE directory='scheduledsend'") != 1 ]]
chown -R root:www-data "$stage/scheduledsend"
find "$stage/scheduledsend" -type d -exec chmod 0755 {} +
find "$stage/scheduledsend" -type f -exec chmod 0644 {} +
# Move old runtime out of plugin discovery; do not delete it.
mv "$GLPI/plugins/scheduledsend" "$stage/previous-runtime"
mv "$stage/scheduledsend" "$GLPI/plugins/scheduledsend"
console plugin:install scheduledsend --username=glpi --force | tee "$EVIDENCE/install.txt"
[[ $(sql -N -e "SELECT version FROM glpi_plugins WHERE directory='scheduledsend'") = "$VERSION" ]]
columns > "$EVIDENCE/after-columns.tsv"
[[ $(awk -F '\t' 'NR>1 && $3=="timestamp"{n++} END{print n+0}' "$EVIDENCE/after-columns.tsv") = 7 ]]
cmp "$EVIDENCE/before-columns.tsv" "$EVIDENCE/after-columns.tsv"
dump_data | sha256sum > "$EVIDENCE/after-data.sha256"
cmp "$EVIDENCE/before-data.sha256" "$EVIDENCE/after-data.sha256"
snapshot_settings > "$EVIDENCE/after-settings.tsv"
cmp "$EVIDENCE/before-settings.tsv" "$EVIDENCE/after-settings.tsv"
native_detector > "$EVIDENCE/after-native-detector.json"
python3 - "$EVIDENCE" <<'PYTHON'
import json, pathlib, sys
root = pathlib.Path(sys.argv[1])
target = {"glpi_plugin_scheduledsend_messages", "glpi_plugin_scheduledsend_events"}
before = set(json.loads((root/'before-native-detector.json').read_text()))
after = set(json.loads((root/'after-native-detector.json').read_text()))
assert not target.intersection(before) and after == before, (before, after)
PYTHON
record UPGRADE PASS '7 TIMESTAMP sin cambios; datos UTC, derechos, cron y ajustes conservados.'
phase=POSTCHECK
console plugin:activate scheduledsend
console plugin:list | tee "$EVIDENCE/plugins-after.txt"
[[ $(sql -N -e "SELECT CONCAT(version,':',state) FROM glpi_plugins WHERE directory='scheduledsend'") = "$VERSION:1" ]]
for service in apache2 mariadb; do systemctl is-active "$service"; done | tee "$EVIDENCE/services-after.txt"
check_isolation
curl -fsS http://127.0.0.1:8025/api/v1/messages > "$EVIDENCE/mail-after.json"
python3 - "$EVIDENCE" <<'PY'
import json, pathlib, sys
root = pathlib.Path(sys.argv[1])
assert json.loads((root/'mail-before.json').read_text())['total'] == json.loads((root/'mail-after.json').read_text())['total']
PY
(cd "$GLPI/plugins/scheduledsend"; sha256sum -c RUNTIME-SHA256SUMS) > "$EVIDENCE/runtime-after.txt"
cmp "$GLPI/plugins/scheduledsend/RUNTIME-SHA256SUMS" "$EVIDENCE/RC-RUNTIME-SHA256SUMS"
record POSTCHECK PASS 'Plugin activo, servicios activos, cron sigue aislado, Mailpit sin incremento.'
record FUNCTIONAL PENDING 'Ejecutar regresion Ticket/Change, ACL/reportes, TinyMCE, presets y navegacion segun QA-1.2.0-rc.1.md.'
record QA-UPGRADE PASS 'Actualizacion de laboratorio verificada; no equivale a aceptacion funcional ni autoriza produccion.'
completed=1
