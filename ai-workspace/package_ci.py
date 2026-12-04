#!/usr/bin/env python3
"""Create reproducible CI-only installable ZIPs from one committed AI Workspace tree."""
import argparse
import hashlib
import io
import json
import re
import subprocess
from pathlib import Path
from zipfile import ZIP_DEFLATED, ZipFile, ZipInfo
from release_audit import load_audit, boundary

PREFIX = "ai-workspace/wp-content/"
THEME = "themes/projifylab/"
PLUGIN = "plugins/projifylab-core/"
REQUIRED = {THEME+"style.css", THEME+"index.php", PLUGIN+"projifylab-core.php"}

def git(*args):
    return subprocess.check_output(["git", *args])

def digest(data):
    return hashlib.sha256(data).hexdigest()

def build_zip(entries):
    out = io.BytesIO()
    with ZipFile(out, "w", compression=ZIP_DEFLATED, compresslevel=9) as z:
        for name, data in sorted(entries.items()):
            info = ZipInfo(name, (1980, 1, 1, 0, 0, 0))
            info.external_attr = 0o100644 << 16
            info.compress_type = ZIP_DEFLATED
            z.writestr(info, data)
    result = out.getvalue()
    with ZipFile(io.BytesIO(result)) as z:
        if z.testzip() is not None or set(z.namelist()) != set(entries):
            raise RuntimeError("Archive verification failed")
        for name, data in entries.items():
            if digest(z.read(name)) != digest(data):
                raise RuntimeError("Content mismatch: "+name)
    return result

def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("--out", type=Path, required=True)
    args = p.parse_args()
    commit = git("rev-parse", "HEAD").decode().strip()
    if not re.fullmatch("[0-9a-f]{40}", commit):
        raise RuntimeError("Invalid commit")
    if git("status","--porcelain","--",PREFIX):
        raise RuntimeError("Source tree is dirty")
    entries = {}
    for record in git("ls-tree", "-rz", commit, "--", PREFIX).split(b"\0"):
        if not record:
            continue
        metadata, path = record.split(b"\t", 1)
        mode, kind, sha = metadata.decode().split()
        path = path.decode("utf-8")
        rel = path[len(PREFIX):]
        if not rel.startswith((THEME,PLUGIN)):
            raise RuntimeError("Unexpected package content: "+path)
        if mode not in ("100644","100755") or kind != "blob":
            raise RuntimeError("Unsupported Git entry: "+path)
        if any(part.startswith(".") for part in rel.split("/")) or not re.fullmatch(r"[A-Za-z0-9_./-]+", rel):
            raise RuntimeError("Unexpected filename: "+path)
        if not rel.lower().endswith((".php",".js",".css",".png",".jpg",".jpeg",".svg",".webp",".json",".woff2",".txt",".md")):
            raise RuntimeError("Unsupported package file: "+path)
        entries[rel] = git("cat-file","blob",sha)
    if not REQUIRED <= entries.keys():
        raise RuntimeError("Missing required entrypoints")
    version = re.compile(rb"(?im)^\s*(?:\*\s*)?Version:\s*([0-9.]+)\s*$")
    versions = [version.search(entries[p]) for p in (THEME+"style.css",PLUGIN+"projifylab-core.php")]
    if not all(versions) or versions[0].group(1) != versions[1].group(1):
        raise RuntimeError("Plugin and theme versions must agree")
    v = versions[0].group(1).decode()
    suffix = f"{v}-{commit[:12]}-ci"
    products = {
        f"ProjifyLab-wp-content-{suffix}.zip": {"wp-content/"+k:b for k,b in entries.items()},
        f"projifylab-theme-{suffix}.zip": {k[len("themes/"):]:b for k,b in entries.items() if k.startswith(THEME)},
        f"projifylab-core-{suffix}.zip": {k[len("plugins/"):]:b for k,b in entries.items() if k.startswith(PLUGIN)},
    }
    audit = load_audit()
    boundary()
    args.out.mkdir(parents=True,exist_ok=False)
    report = {"commit":commit,"source_version":v,"status":"CI_BUILD_ONLY_NOT_RELEASED",
              "release_eligibility":audit["release"], "open_acceptance_ids":[r["id"] for r in audit["requirements"]],
              "blocked_live_gates":[g["id"] for g in audit["external_gates"]],
              "live_acceptance":"NOT_VERIFIED", "files":{k:digest(b) for k,b in sorted(entries.items())}, "packages":{}}
    for name, content in products.items():
        blob = build_zip(content)
        (args.out/name).write_bytes(blob)
        report["packages"][name] = {"sha256":digest(blob),"bytes":len(blob)}
    (args.out/"manifest.json").write_text(json.dumps(report,indent=2)+"\n",encoding="utf-8")
    print(json.dumps(report["packages"],indent=2))

if __name__ == "__main__":
    main()
