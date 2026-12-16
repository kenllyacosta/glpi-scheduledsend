#!/usr/bin/env python3
"""Validate the non-submitted catalog descriptor without claiming URL availability."""
from pathlib import Path
import re
import struct
import xml.etree.ElementTree as ET

root_dir = Path(__file__).resolve().parent.parent
catalog_dir = root_dir / "catalog"
root = ET.parse(catalog_dir / "scheduledsend.xml.template").getroot()
assert root.tag == "root"
assert root.findtext("name") == "ScheduledSend"
assert root.findtext("key") == "scheduledsend"
assert root.findtext("state") == "stable"
assert root.findtext("license") == "GPL-3.0-or-later"
assert root.findtext("authors/author") == "ASOTECH"
for length in ("short", "long"):
    for language in ("en", "es", "fr"):
        assert root.findtext(f"description/{length}/{language}").strip()
for version in root.findall("versions/version"):
    number = version.findtext("num")
    assert re.fullmatch(r"\d+\.\d+\.\d+", number)
    assert version.findtext("compatibility") == "12.0.3"
    expected_url = (
        "https://github.com/kenllyacosta/glpi-scheduledsend/releases/download/"
        f"v{number}/scheduledsend-{number}.tar.gz"
    )
    assert version.findtext("download_url") == expected_url
png = (catalog_dir / "scheduledsend.png").read_bytes()
assert png[:8] == b"\x89PNG\r\n\x1a\n"
assert png[12:16] == b"IHDR"
assert struct.unpack(">II", png[16:24]) == (40, 40)
print("PASS catalog draft structure, exact GLPI constraint, stable asset URL format, 40x40 logo")
