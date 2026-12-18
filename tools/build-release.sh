#!/usr/bin/env bash
set -Eeuo pipefail
ROOT=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)
OUT=$(realpath -m "${1:-$ROOT/dist}")
version_args=()
if [[ $# -gt 2 ]]; then
    echo "Usage: $0 [output-directory] [expected-version]" >&2
    exit 1
fi
if [[ $# -eq 2 ]]; then
    version_args=(--expected-version "$2")
fi
VERSION=$(python3 "$ROOT/tools/validate-package.py" --version-only "${version_args[@]}")
NAME="scheduledsend-$VERSION"
mkdir -p "$OUT"
[[ -z $(find "$OUT" -mindepth 1 -print -quit) ]] || { echo "Output must be empty: $OUT" >&2; exit 1; }
(cd "$ROOT"; sha256sum -c RUNTIME-SHA256SUMS)
TMP=$(mktemp -d)
trap 'rm -rf -- "$TMP"' EXIT
mkdir "$TMP/scheduledsend"
for item in setup.php hook.php logo.png src templates public LICENSE README.md CHANGELOG.md SECURITY.md CONTRIBUTING.md RELEASE-NOTES.md RUNTIME-SHA256SUMS docs; do
    cp -a "$ROOT/$item" "$TMP/scheduledsend/"
done
[[ -z $(find "$TMP" -type l -print -quit) ]]
# Canonical archive timestamp (2026-12-16 00:00 UTC), independent of build time.
STAMP=1797379200
find "$TMP" -type d -exec chmod 0755 {} +
find "$TMP" -type f -exec chmod 0644 {} +
find "$TMP" -exec touch -d "@$STAMP" {} +
(cd "$TMP" && find scheduledsend -print | LC_ALL=C sort | TZ=UTC zip -X -q "$OUT/$NAME.zip" -@)
tar --sort=name --mtime="@$STAMP" --owner=0 --group=0 --numeric-owner -C "$TMP" -cf - scheduledsend | gzip -n > "$OUT/$NAME.tar.gz"
(cd "$OUT" && sha256sum "$NAME.zip" "$NAME.tar.gz" > "$NAME.sha256")
python3 "$ROOT/tools/validate-package.py" "$OUT" --expected-version "$VERSION"
echo "Built and verified ScheduledSend $VERSION runtime: $OUT"
