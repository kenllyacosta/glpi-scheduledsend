#!/usr/bin/env python3
"""Validate exact ScheduledSend release bytes and safely extract both archive formats."""

import argparse
import hashlib
import re
import stat
import sys
import tarfile
import tempfile
import zipfile
from pathlib import Path


ROOT = Path(__file__).resolve().parent.parent
ROOT_FILES = (
    "setup.php",
    "hook.php",
    "logo.png",
    "LICENSE",
    "README.md",
    "CHANGELOG.md",
    "SECURITY.md",
    "CONTRIBUTING.md",
    "RELEASE-NOTES.md",
    "RUNTIME-SHA256SUMS",
)
DIRECTORY_SUFFIXES = {
    "src": (".php",),
    "templates": (".html.twig",),
    "public": (".js",),
    "docs": (".md", ".sha256"),
}
VERSION_PATTERN = (
    r"(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)"
    r"(?:-[A-Za-z0-9]+(?:[.-][A-Za-z0-9]+)*)?"
)
SAFE_COMPONENT = re.compile(r"[A-Za-z0-9_][A-Za-z0-9_.-]*")


def require(condition, message):
    if not condition:
        raise ValueError(message)


def sha256(data):
    return hashlib.sha256(data).hexdigest()


def version_of(setup):
    matches = re.findall(
        r"^const PLUGIN_SCHEDULEDSEND_VERSION = '(" + VERSION_PATTERN + r")';$",
        setup.decode("utf-8"),
        re.MULTILINE,
    )
    require(len(matches) == 1, "setup.php must define one canonical plugin version")
    return matches[0]


def read_regular(path):
    require(path.is_file() and not path.is_symlink(), f"Not a regular file: {path}")
    return path.read_bytes()


def safe_relative(path):
    return all(SAFE_COMPONENT.fullmatch(part) for part in path.split("/"))


def runtime_manifest(files):
    """Require exactly one SHA-256 entry for every runtime file, no extras."""
    expected = {
        name for name in files
        if name in ("setup.php", "hook.php", "logo.png")
        or name.startswith(("src/", "templates/", "public/"))
    }
    seen = set()
    manifest = files["RUNTIME-SHA256SUMS"]
    require(manifest.endswith(b"\n"), "Runtime manifest requires LF line endings")
    for line in manifest.decode("ascii").splitlines():
        match = re.fullmatch(r"([a-f0-9]{64})  \./(.+)", line)
        require(match is not None, "Invalid runtime manifest line")
        digest, name = match.groups()
        require(name in expected and name not in seen, f"Unexpected/duplicate manifest file: {name}")
        require(digest == sha256(files[name]), f"Runtime SHA-256 mismatch: {name}")
        seen.add(name)
    require(seen == expected, "Runtime manifest does not cover every runtime file")
    return len(seen)


def source_bundle(root):
    files = {name: read_regular(root / name) for name in ROOT_FILES}
    for directory, suffixes in DIRECTORY_SUFFIXES.items():
        start = root / directory
        require(start.is_dir() and not start.is_symlink(), f"Missing regular directory: {directory}")
        for path in start.rglob("*"):
            name = path.relative_to(root).as_posix()
            require(safe_relative(name), f"Unsafe source path: {name}")
            require(not path.is_symlink(), f"Unexpected symlink: {name}")
            if path.is_dir():
                continue
            require(name.endswith(suffixes), f"Non-release file inside {directory}: {name}")
            files[name] = read_regular(path)
    runtime_manifest(files)
    return files


def expected_paths(files):
    paths = {"scheduledsend": True}
    for relative in files:
        full = "scheduledsend/" + relative
        paths[full] = False
        parts = full.split("/")
        for index in range(1, len(parts)):
            paths["/".join(parts[:index])] = True
    return paths


def normalized_member(raw_name, is_directory):
    name = raw_name[:-1] if is_directory and raw_name.endswith("/") else raw_name
    require(safe_relative(name), f"Unsafe archive path: {raw_name!r}")
    return name


def checked_members(members, paths):
    """Check all names and types before writing any extracted file."""
    seen = set()
    result = {}
    for raw_name, is_directory, size, opener in members:
        name = normalized_member(raw_name, is_directory)
        require(name in paths and paths[name] == is_directory, f"Unexpected archive entry: {name}")
        require(name not in seen, f"Duplicate archive entry: {name}")
        seen.add(name)
        result[name] = (size, opener)
    require(seen == set(paths), "Archive contents differ from expected release file set")
    return result


def extract_and_verify(entries, expected, directory):
    root = directory / "scheduledsend"
    root.mkdir()
    for relative, original in sorted(expected.items()):
        size, opener = entries["scheduledsend/" + relative]
        require(size == len(original), f"Unexpected archived size: {relative}")
        with opener() as stream:
            # Bound decompression to the exact expected source size plus one byte.
            content = stream.read(len(original) + 1)
        require(content == original, f"Archive contents differ from source: {relative}")
        destination = root / relative
        destination.parent.mkdir(parents=True, exist_ok=True)
        destination.write_bytes(content)
    extracted = source_bundle(root)
    require(extracted == expected, "Extracted bundle differs from source")
    return runtime_manifest(extracted)


def zip_members(archive):
    for item in archive.infolist():
        is_directory = item.is_dir()
        mode = stat.S_IFMT(item.external_attr >> 16)
        allowed_mode = stat.S_IFDIR if is_directory else stat.S_IFREG
        require(mode in (0, allowed_mode), f"Unexpected ZIP member type: {item.filename}")
        require(item.orig_filename == item.filename, "ZIP filename contains an invalid NUL")
        require(not item.flag_bits & 1, f"Encrypted ZIP member: {item.filename}")
        yield item.filename, is_directory, item.file_size, lambda item=item: archive.open(item)


def tar_members(archive):
    for item in archive.getmembers():
        require(item.isdir() or item.isreg(), f"Unexpected tar member type: {item.name}")
        require(not item.issparse(), f"Sparse tar member: {item.name}")
        yield item.name, item.isdir(), item.size, lambda item=item: archive.extractfile(item)


def verify_archive(path, files, *, is_zip):
    paths = expected_paths(files)
    with tempfile.TemporaryDirectory(prefix="scheduledsend-verify-") as temporary:
        if is_zip:
            with zipfile.ZipFile(path) as archive:
                entries = checked_members(zip_members(archive), paths)
                count = extract_and_verify(entries, files, Path(temporary))
        else:
            with tarfile.open(path, "r:gz") as archive:
                entries = checked_members(tar_members(archive), paths)
                count = extract_and_verify(entries, files, Path(temporary))
    print(f"PASS {path.name}: safe archive paths, exact source files, {count} extracted runtime hashes")


def verify_assets(output, files, version):
    stem = f"scheduledsend-{version}"
    names = [stem + suffix for suffix in (".zip", ".tar.gz", ".sha256")]
    require(output.is_dir() and not output.is_symlink(), f"Invalid output directory: {output}")
    require({path.name for path in output.iterdir()} == set(names), "Unexpected release assets")
    for name in names:
        require((output / name).is_file() and not (output / name).is_symlink(), f"Invalid asset: {name}")
    checksums = "".join(f"{sha256(read_regular(output / name))}  {name}\n" for name in names[:2])
    require(read_regular(output / names[2]) == checksums.encode("ascii"), "Asset SHA-256 manifest mismatch")
    verify_archive(output / names[0], files, is_zip=True)
    verify_archive(output / names[1], files, is_zip=False)
    print(f"PASS {names[2]}: both release archive digests match")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("directory", type=Path, nargs="?", help="Directory with ZIP, TAR.GZ and SHA256")
    parser.add_argument("--version-only", action="store_true", help="Print the verified source version")
    parser.add_argument("--expected-version", help="Require this exact source version")
    options = parser.parse_args()
    try:
        files = source_bundle(ROOT)
        version = version_of(files["setup.php"])
        if options.expected_version:
            require(version == options.expected_version, f"Expected version {options.expected_version}; source is {version}")
        if options.version_only:
            require(options.directory is None, "--version-only does not accept a release directory")
            print(version)
        else:
            require(options.directory is not None, "Release directory required")
            verify_assets(options.directory, files, version)
        return 0
    except (OSError, ValueError, UnicodeError, tarfile.TarError, zipfile.BadZipFile, RuntimeError) as exc:
        print(f"Package validation failed: {exc}", file=sys.stderr)
        return 1


if __name__ == "__main__":
    sys.exit(main())
