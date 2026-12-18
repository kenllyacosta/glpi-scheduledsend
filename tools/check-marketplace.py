#!/usr/bin/env python3
"""Fail on new raw SQL entry points; report documented GLPI 12.0.3 exceptions.

Not a security scanner or approval. Native CREATE TABLE statements follow the
developer tutorial; locking reads must remain pending upstream API review.
"""
from collections import Counter
from pathlib import Path
import re

root = Path(__file__).resolve().parent.parent
allowed = {
    "hook.php": Counter({"doQuery": 1}),
    "src/EntitySettings.php": Counter({"doQuery": 1}),
    "src/Repository.php": Counter({"doQuery": 1}),
    "src/Mentions.php": Counter({"doQuery": 1}),
    "src/UtcDatabase.php": Counter({"doQuery": 2}),
}
# The checks are scoped to PHP runtime, not native tests or dev tools.
files = [root / "hook.php", root / "setup.php", *sorted((root / "src").rglob("*.php"))]
calls = re.compile(r"->\s*(doQuery|query|queryOrDie|prepare|exec|executeStatement|multi_query)\s*\(")
seen = {}
for path in files:
    name = path.relative_to(root).as_posix()
    source = path.read_text(encoding="utf-8")
    counts = Counter(calls.findall(source))
    if counts:
        seen[name] = counts
    assert counts == allowed.get(name, Counter()), f"SQL entry point changed: {name}: {counts}"
    assert not re.search(r"\b(?:mysqli_query|mysqli_prepare|mysqli_multi_query)\s*\(", source), name
    assert not re.search(r"\bALTER\s+TABLE\b", source, re.I), f"Raw upgrade DDL: {name}"
assert set(seen) == set(allowed)
repo = (root / "src/Repository.php").read_text()
assert "new \\Migration(" in repo and "->addField(" in repo and "->addKey(" in repo
assert "->executeMigration(" in repo
assert "FOR UPDATE" in repo and "FOR UPDATE" in (root / "src/Mentions.php").read_text()
print("PASS runtime database entry-point allowlist; native additive and timestamp migrations")
print("REVIEW: 3 static CREATE statements (2 from schema(), 1 entity settings);")
print("REVIEW: 2 session-only UTC read/set entry points; native GLPI timezone setter also mutates PHP/user state.")
print("REVIEW: 2 scoped transactional locking SELECTs; GLPI native locking API review outstanding.")
