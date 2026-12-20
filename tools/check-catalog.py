#!/usr/bin/env python3
"""Validate the non-submitted catalog descriptor without claiming URL availability."""
from pathlib import Path
import re
import struct
import xml.etree.ElementTree as ET

root_dir = Path(__file__).resolve().parent.parent
catalog_dir = root_dir / "catalog"
descriptor = catalog_dir / "scheduledsend.xml"
assert descriptor.read_bytes() == (catalog_dir / "scheduledsend.xml.template").read_bytes()
root = ET.parse(descriptor).getroot()
setup = (root_dir / "setup.php").read_text()
canonical = re.search(r"^const PLUGIN_SCHEDULEDSEND_VERSION = '([^']+)';$", setup, re.M).group(1)
# A candidate must never advertise an unpublished archive in the stable catalog.
def version_tuple(value):
    assert re.fullmatch(r"\d+\.\d+\.\d+", value)
    return tuple(map(int, value.split(".")))

latest = root.findtext("versions/version/num")
if "-" in canonical:
    assert not (catalog_dir / "pending-release.txt").exists()
    assert version_tuple(latest) < version_tuple(canonical.split("-", 1)[0])
else:
    # An explicit, one-version promotion marker permits keeping the previous
    # verified stable listing until the new public archives actually exist.
    pending = catalog_dir / "pending-release.txt"
    if pending.exists():
        assert pending.read_text() == canonical + "\n"
        assert (canonical, latest) in (("1.2.0", "1.1.2"), ("1.2.1", "1.2.0"))
        print(f"REVIEW: pending catalog switch after public v{canonical} release")
    else:
        assert latest == canonical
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
def verify_png(path, size):
    assert not path.is_symlink()
    png = path.read_bytes()
    assert png[:8] == b"\x89PNG\r\n\x1a\n"
    assert png[12:16] == b"IHDR"
    assert struct.unpack(">II", png[16:24]) == (size, size)
    assert png[24:26] == bytes([8, 6]), "Use 8-bit RGBA"
    print(f"PASS {path.name}: {size}x{size} RGBA PNG")


verify_png(catalog_dir / "scheduledsend.png", 40)
verify_png(catalog_dir / "scheduledsend-64.png", 64)
verify_png(root_dir / "logo.png", 128)
verify_png(catalog_dir / "scheduledsend-256.png", 256)
svg = ET.parse(catalog_dir / "scheduledsend.svg").getroot()
assert svg.tag == "{http://www.w3.org/2000/svg}svg"
assert svg.attrib["viewBox"] == "0 0 128 128"
print("PASS catalog draft structure, exact GLPI constraint, stable asset URL format, branding assets")
