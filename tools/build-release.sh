#!/usr/bin/env bash
set -Eeuo pipefail
ROOT=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)
OUT=$(realpath -m "${1:-$ROOT/dist}")
VERSION=0.9.0-rc.1
NAME="scheduledsend-$VERSION"
mkdir -p "$OUT"
for file in "$NAME.zip" "$NAME.tar.gz" "$NAME.sha256"; do
  [[ ! -e "$OUT/$file" ]] || { echo "Output exists: $OUT/$file" >&2; exit 1; }
done
(cd "$ROOT"; sha256sum -c RUNTIME-SHA256SUMS)
TMP=$(mktemp -d)
trap 'rm -rf -- "$TMP"' EXIT
mkdir "$TMP/scheduledsend"
for item in setup.php hook.php src templates LICENSE README.md CHANGELOG.md SECURITY.md CONTRIBUTING.md RELEASE-NOTES.md RUNTIME-SHA256SUMS docs; do
    cp -a "$ROOT/$item" "$TMP/scheduledsend/"
done
[[ -z $(find "$TMP" -type l -print -quit) ]]
# Canonical timestamp for this RC (2026-12-15 00:00 UTC).
STAMP=1797292800
find "$TMP" -type d -exec chmod 0755 {} +
find "$TMP" -type f -exec chmod 0644 {} +
find "$TMP" -exec touch -d "@$STAMP" {} +
(cd "$TMP" && find scheduledsend -print | LC_ALL=C sort | TZ=UTC zip -X -q "$OUT/$NAME.zip" -@)
tar --sort=name --mtime="@$STAMP" --owner=0 --group=0 --numeric-owner -C "$TMP" -cf - scheduledsend | gzip -n > "$OUT/$NAME.tar.gz"
(cd "$OUT" && sha256sum "$NAME.zip" "$NAME.tar.gz" > "$NAME.sha256")
echo "Built frozen RC runtime: $OUT"
