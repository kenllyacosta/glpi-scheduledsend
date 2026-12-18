#!/usr/bin/env python3
"""Validate actual public stable assets referenced by the catalog (no credentials)."""
import hashlib
import io
from pathlib import Path, PurePosixPath
import re
import tarfile
import urllib.request
import xml.etree.ElementTree as ET

root = Path(__file__).resolve().parent.parent
xml = ET.parse(root / "catalog/scheduledsend.xml").getroot()
MAX_BYTES = 16 * 1024 * 1024

def fetch(url):
    assert url.startswith("https://")
    req = urllib.request.Request(url, headers={"User-Agent": "ScheduledSend-catalog-validation"})
    with urllib.request.urlopen(req, timeout=30) as response:
        assert response.status == 200
        data = response.read(MAX_BYTES + 1)
    assert len(data) <= MAX_BYTES, url
    return data

for tag in ("homepage", "download", "issues", "readme", "logo"):
    content = fetch(xml.findtext(tag))
    assert content, tag
    if tag == "logo":
        assert content[:8] == b"\x89PNG\r\n\x1a\n"
    print("PASS public URL:", tag)

for version in xml.findall("versions/version"):
    number = version.findtext("num")
    url = version.findtext("download_url")
    name = f"scheduledsend-{number}"
    assert url.endswith(name + ".tar.gz")
    checksums = fetch(url.removesuffix(".tar.gz") + ".sha256").decode("ascii")
    expected = {}
    for line in checksums.splitlines():
        match = re.fullmatch(r"([0-9a-f]{64})  (.+)", line)
        assert match, "invalid release checksum entry"
        digest, filename = match.groups()
        assert filename not in expected
        expected[filename] = digest
    assert set(expected) == {name + ".zip", name + ".tar.gz"}
    archive = fetch(url)
    assert hashlib.sha256(archive).hexdigest() == expected[name + ".tar.gz"]
    with tarfile.open(fileobj=io.BytesIO(archive), mode="r:gz") as tar:
        seen = set()
        for member in tar:
            path = PurePosixPath(member.name)
            assert not path.is_absolute() and ".." not in path.parts
            assert path.parts and path.parts[0] == "scheduledsend"
            assert member.isdir() or member.isfile()
            assert member.name not in seen
            seen.add(member.name)
        setup = tar.extractfile("scheduledsend/setup.php").read(100_001)
        assert len(setup) <= 100_000
        assert f"const PLUGIN_SCHEDULEDSEND_VERSION = '{number}';".encode() in setup
    package_zip = fetch(url.removesuffix(".tar.gz") + ".zip")
    assert hashlib.sha256(package_zip).hexdigest() == expected[name + ".zip"]
    print("PASS published stable archive, layout, version, ZIP/TAR checksums:", number)

for screenshot in xml.findall("screenshots/screenshot"):
    url = (screenshot.text or "").strip()
    data = fetch(url)
    assert data[:8] == b"\\x89PNG\\r\\n\\x1a\\n", "invalid screenshot PNG"
    print("PASS public screenshot:", url)
