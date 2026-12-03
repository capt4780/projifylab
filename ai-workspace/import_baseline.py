#!/usr/bin/env python3
"""Import the existing AI Workspace package without touching Utilities."""
import argparse
import os
from pathlib import Path, PurePosixPath
import shutil
import stat
import tempfile
import zipfile

ROOT = Path(__file__).resolve().parent
ALLOWED = ("wp-content/themes/projifylab/", "wp-content/plugins/projifylab-core/")
REQUIRED = {"wp-content/themes/projifylab/style.css",
            "wp-content/themes/projifylab/index.php",
            "wp-content/plugins/projifylab-core/projifylab-core.php"}
LIMIT = 100 * 1024 * 1024

def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("archive", type=Path)
    args = parser.parse_args()
    target = ROOT / "wp-content"
    if target.exists():
        raise SystemExit("Target already exists; refusing to overwrite.")
    if not args.archive.is_file():
        raise SystemExit("ZIP file not found.")
    with zipfile.ZipFile(args.archive) as z, tempfile.TemporaryDirectory(dir=ROOT) as tmp:
        seen = set()
        total = 0
        for item in z.infolist():
            name = item.filename
            p = PurePosixPath(name)
            if p.is_absolute() or ".." in p.parts or "\\" in name or ":" in name:
                raise SystemExit("Unsafe path: " + name)
            if stat.S_ISLNK(item.external_attr >> 16):
                raise SystemExit("Symlink not allowed: " + name)
            if item.is_dir() or not name.startswith(ALLOWED):
                continue
            if name in seen:
                raise SystemExit("Duplicate entry: " + name)
            seen.add(name)
            total += item.file_size
            if total > LIMIT:
                raise SystemExit("Archive exceeds import size limit.")
            dst = Path(tmp).joinpath(*p.parts)
            dst.parent.mkdir(parents=True, exist_ok=True)
            with z.open(item) as src, dst.open("xb") as out:
                shutil.copyfileobj(src, out)
        if not REQUIRED <= seen:
            raise SystemExit("Missing required theme/plugin files.")
        os.rename(Path(tmp) / "wp-content", target)
    print("Imported", len(seen), "files into", target)
    print("Review and test source before committing. Import is NOT a release.")

if __name__ == "__main__":
    main()
