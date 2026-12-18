#!/usr/bin/env bash
# ASOTECH approved production window only; NO global migration, scheduler change or automatic rollback.
set -Eeuo pipefail
umask 077
[[ $UID = 0 && $# = 1 ]] || { echo "Usage: sudo bash $0 /absolute/path/verified-release-directory"; exit 1; }
[[ $(hostname -s) = vmi3832166 ]] || { echo 'Wrong host'; exit 1; }
GLPI=/var/www/glpi
DB=glpi_db
VERSION=1.1.2
DIST=$(realpath "$1")
ARCHIVE="$DIST/scheduledsend-$VERSION.tar.gz"
CHECKSUM="$DIST/scheduledsend-$VERSION.sha256"
[[ $(basename "$ARCHIVE") = "scheduledsend-$VERSION.tar.gz" && $(basename "$CHECKSUM") = "scheduledsend-$VERSION.sha256" ]]
EVIDENCE=$(mktemp -d /root/scheduledsend-prod-112.XXXXXX)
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
        record "$phase" FAIL 'Mantener acceso y scheduler GLPI aislados; no reintentar. Si DDL comenzó, conservar runtime y respaldo consistente.'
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
    [[ $(systemctl is-active cron) = active ]]
    ! pgrep -af '[p]hp.*(front/cron.php|task:run|scheduledsendpublish)' > "$EVIDENCE/active-workers.txt"
    [[ $(sql -N -e "SELECT COUNT(*) FROM glpi_plugin_scheduledsend_messages WHERE state IN ('pending','processing','retry_wait','suspended','failed')") = 0 ]]
    [[ $(sql -N -e "SELECT COUNT(*) FROM glpi_queuednotifications WHERE is_deleted=0 AND sent_time IS NULL") = 0 ]]
}
for service in apache2 mariadb cron; do systemctl is-active "$service"; done | tee "$EVIDENCE/services-before.txt"
check_isolation
identity=$(cd "$GLPI"; sudo -u www-data php -r 'require "vendor/autoload.php"; $GLOBALS["kernel"] = new \Glpi\Kernel\Kernel(); $GLOBALS["kernel"]->boot(); global $DB; echo $DB->doQuery("SELECT DATABASE() AS db")->fetch_assoc()["db"];')
[[ $identity = "$DB" ]]
[[ $(sql -N -e "SELECT version FROM glpi_plugins WHERE directory='scheduledsend' AND state=1") = 1.1.1 ]]
[[ $(sql -N -e "SELECT value FROM glpi_configs WHERE context='core' AND name='url_base'") = https://soporte.aslan.com.do ]]
console --version | tee "$EVIDENCE/glpi-version.txt"
grep -Fx "GLPI CLI 12.0.3" "$EVIDENCE/glpi-version.txt"
[[ $(sql -N -e "SELECT COUNT(*) FROM glpi_crontasks WHERE name='scheduledsendpublish'") = 1 ]]
console plugin:list > "$EVIDENCE/plugins-before.txt"
[[ -t 0 ]] || { echo "Se requiere confirmacion interactiva del operador"; exit 1; }
echo "Confirme ventana aprobada, snapshot consistente verificado, bloqueo de escrituras HTTP/API, scheduler GLPI aislado (sin detener servicios) y sin workers externos."
read -r -p "Escriba PRO-112-APROBADO: " confirmation
[[ $confirmation = PRO-112-APROBADO ]]
check_isolation
[[ -f "$GLPI/plugins/scheduledsend/setup.php" && ! -L "$GLPI/plugins/scheduledsend" && ! -e "$GLPI/marketplace/scheduledsend" ]]
(cd "$GLPI/plugins/scheduledsend"; sha256sum -c RUNTIME-SHA256SUMS) > "$EVIDENCE/runtime-before.txt"
# The expected digest comes from the same verified Actions artifact.
[[ $(wc -l < "$CHECKSUM") = 2 ]]
for name in "scheduledsend-$VERSION.tar.gz" "scheduledsend-$VERSION.zip"; do
    expected=$(awk -v n="$name" '$2==n {print $1}' "$CHECKSUM")
    [[ $expected =~ ^[a-f0-9]{64}$ ]]
    (cd "$DIST"; printf '%s  %s\n' "$expected" "$name" | sha256sum -c -)
done
cp "$CHECKSUM" "$EVIDENCE/release.sha256"
# Candidate artifacts have safe paths and exact manifests; refuse links and unusual entries.
python3 - "$ARCHIVE" <<'PY'
import sys, tarfile, pathlib
with tarfile.open(sys.argv[1], 'r:gz') as t:
    seen = set()
    for item in t:
        assert item.name not in seen
        seen.add(item.name)
        p = pathlib.PurePosixPath(item.name)
        assert p.parts and p.parts[0] == 'scheduledsend' and '..' not in p.parts and not p.is_absolute()
        assert item.isfile() or item.isdir()
PY
stage=$(mktemp -d /var/www/.scheduledsend-prod-stage.XXXXXX)
tar -xzf "$ARCHIVE" -C "$stage" --no-same-owner --no-same-permissions
(cd "$stage/scheduledsend"; sha256sum -c RUNTIME-SHA256SUMS) > "$EVIDENCE/runtime-candidate.txt"
grep -Fx "const PLUGIN_SCHEDULEDSEND_VERSION = '$VERSION';" "$stage/scheduledsend/setup.php"
find "$stage/scheduledsend" -type f -name '*.php' -print0 | xargs -0 -n1 php -l > "$EVIDENCE/lint.txt"
record PRECHECK PASS 'Host/base exactos, 1.1.1 activa, aislamiento confirmado, colas vacias y release estable verificado.'
phase=BACKUP
mariadb-dump --single-transaction --routines --events --triggers --tz-utc "$DB" | gzip > "$EVIDENCE/glpi_db.sql.gz"
tar -czf "$EVIDENCE/runtime-111.tar.gz" -C "$GLPI/plugins" scheduledsend
gzip -t "$EVIDENCE/glpi_db.sql.gz"
tar -tzf "$EVIDENCE/runtime-111.tar.gz" > "$EVIDENCE/backup-runtime-files.txt"
(cd "$EVIDENCE"; sha256sum glpi_db.sql.gz runtime-111.tar.gz > backups.sha256; sha256sum -c backups.sha256)
dump_data | sha256sum > "$EVIDENCE/before-data.sha256"
columns > "$EVIDENCE/before-columns.tsv"
native_detector > "$EVIDENCE/before-native-detector.json"
[[ $(awk -F '\t' 'NR>1 && $3=="datetime"{n++} END{print n+0}' "$EVIDENCE/before-columns.tsv") = 7 ]]
snapshot_settings > "$EVIDENCE/before-settings.tsv"
record BACKUP PASS 'Respaldo de base y runtime; digests de datos y configuracion.'
phase=MIGRATION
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
if [[ $(sql -N -e "SELECT state FROM glpi_plugins WHERE directory='scheduledsend'") = 1 ]]; then
    console plugin:deactivate scheduledsend
fi
[[ $(sql -N -e "SELECT version FROM glpi_plugins WHERE directory='scheduledsend'") = "$VERSION" ]]
columns > "$EVIDENCE/after-columns.tsv"
[[ $(awk -F '\t' 'NR>1 && $3=="timestamp"{n++} END{print n+0}' "$EVIDENCE/after-columns.tsv") = 7 ]]
sed $'s/\tdatetime\t/\ttimestamp\t/g' "$EVIDENCE/before-columns.tsv" > "$EVIDENCE/expected-columns.tsv"
cmp "$EVIDENCE/expected-columns.tsv" "$EVIDENCE/after-columns.tsv"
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
assert target <= before and after == before - target, (before, after)
PYTHON
record MIGRATION PASS '7 TIMESTAMP exactos; datos UTC, derechos, cron y ajustes conservados.'
phase=POSTCHECK
console plugin:activate scheduledsend
console plugin:list | tee "$EVIDENCE/plugins-after.txt"
[[ $(sql -N -e "SELECT CONCAT(version,':',state) FROM glpi_plugins WHERE directory='scheduledsend'") = "$VERSION:1" ]]
for service in apache2 mariadb; do systemctl is-active "$service"; done | tee "$EVIDENCE/services-after.txt"
check_isolation
(cd "$GLPI/plugins/scheduledsend"; sha256sum -c RUNTIME-SHA256SUMS) > "$EVIDENCE/runtime-after.txt"
record POSTCHECK PASS 'Plugin activo, servicios activos, GLPI scheduler sigue aislado por operador, sin cola entregable.'
record FUNCTIONAL PENDING 'Validacion visual/HTTP y cron tras reapertura por operador; no enviar correos de prueba a usuarios reales.'
record PRO-MIGRATION PASS 'Migracion controlada comprobada; revisar evidencias antes de reabrir acceso y scheduler.'
completed=1
