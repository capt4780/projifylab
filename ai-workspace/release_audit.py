#!/usr/bin/env python3
"""Validate audit inventory and protect unrelated Utilities paths in CI."""
import argparse
import json
import os
import re
import subprocess
from pathlib import Path

BASELINE = "3f978d4af2955630255735de81e87d8a29d94555"
EXPECTED = {f"PLA-{i:03d}" for i in range(1, 15)} | {"PLA-UI"}
GATES = {"LIVE-OPENROUTER", "LIVE-GOOGLE", "LIVE-GITHUB", "STAGING-DEPLOY", "SECURITY-PERFORMANCE"}

def load_audit():
    path = Path(__file__).resolve().parent / "release-audit.json"
    data = json.loads(path.read_text(encoding="utf-8"))
    reqs = data["requirements"]
    gates = data["external_gates"]
    if len(reqs) != len(EXPECTED) or {x["id"] for x in reqs} != EXPECTED:
        raise RuntimeError("Acceptance inventory incomplete")
    if len(gates) != len(GATES) or {x["id"] for x in gates} != GATES:
        raise RuntimeError("Live gate inventory incomplete")
    # No production authorization is implemented. CI artifacts must stay explicitly non-release.
    if data.get("release") != "BLOCKED":
        raise RuntimeError("Production release is not implemented; do not change BLOCKED")
    if any(x.get("status") not in ("PARTIAL", "BLOCKED") or not x.get("remaining") for x in reqs):
        raise RuntimeError("Unsupported acceptance claim or missing remaining work")
    if any(x.get("status") != "BLOCKED" or not x.get("reason") for x in gates):
        raise RuntimeError("Live acceptance is not verified")
    checkpoints = [c for r in reqs for c in r.get("checkpoints", [])]
    if len(checkpoints) != 75 or any(len(r.get("checkpoints", [])) != 5 for r in reqs):
        raise RuntimeError("Expected exactly five development checkpoints per acceptance group")
    if any(c.get("status") not in ("IMPLEMENTED", "OPEN") or not c.get("name") for c in checkpoints):
        raise RuntimeError("Invalid development checkpoint")
    if not data.get("progress_method", {}).get("production_acceptance_required"):
        raise RuntimeError("Development score must not authorize release")
    return data

CSS = "ai-workspace/wp-content/themes/projifylab/assets/app.css"
TOKENS = {".card": ("padding", 16, 24), ".btn": ("min-height", 42, 48), ".row": ("gap", 8, 14)}

def rd_boundary():
    ref = os.environ.get("GITHUB_REF", "")
    if not ref.startswith("refs/heads/projifylab-rd-"):
        return
    if not re.fullmatch(r"refs/heads/projifylab-rd-[a-f0-9]{24}", ref):
        raise RuntimeError("Invalid R&D branch")
    parent_line = subprocess.check_output(["git", "rev-list", "--parents", "-n", "1", "HEAD"], text=True).split()
    if len(parent_line) != 2:
        raise RuntimeError("R&D commit must have exactly one parent")
    parent = parent_line[1]
    subprocess.check_call(["git","merge-base","--is-ancestor",parent,"origin/projifylab-ai-workspace"])
    changed = subprocess.check_output(["git","diff","--name-only","--no-renames",parent,"HEAD"],text=True).splitlines()
    if changed != [CSS]:
        raise RuntimeError("R&D can change only app.css")
    original = subprocess.check_output(["git","show",parent+":"+CSS]).decode("utf-8")
    result = subprocess.check_output(["git","show","HEAD:"+CSS]).decode("utf-8")
    verify_tokens(original, result)

def locate(source, selector, prop):
    key = {".card":"card_padding", ".btn":"button_height", ".row":"row_gap"}[selector]
    marker = "/*pla-rd:"+key+"*/"
    if source.count(marker) != 1:
        raise RuntimeError("CSS token marker missing or ambiguous: "+key)
    match = re.search(re.escape(marker+prop+":")+r"([0-9]+)px(?=;|\})", source)
    if not match:
        raise RuntimeError("Invalid CSS token declaration: "+key)
    return match.start(1), match.end(1), match.group(1)

def verify_tokens(original, result):
    if original == result:
        raise RuntimeError("R&D candidate has no change")
    for selector,(prop,lo,hi) in TOKENS.items():
        start, stop, _ = locate(original, selector, prop)
        _, _, value = locate(result, selector, prop)
        if not lo <= int(value) <= hi:
            raise RuntimeError("Invalid CSS token value")
        original = original[:start]+value+original[stop:]
    if original != result:
        raise RuntimeError("R&D attempted change outside the three allowed numeric tokens")


def boundary():
    rd_boundary()
    raw = subprocess.check_output(["git", "diff", "--no-renames", "--name-only", "-z", BASELINE, "HEAD"])
    changed = [p.decode("utf-8") for p in raw.split(b"\0") if p]
    bad = [p for p in changed if not (p.startswith("ai-workspace/") or p == ".github/workflows/ai-workspace-ci.yml")]
    if bad:
        raise RuntimeError("Unrelated repository paths changed: " + ", ".join(bad))

if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--require-release", action="store_true")
    args = parser.parse_args()
    audit = load_audit()
    boundary()
    css = (Path(__file__).resolve().parent / CSS.removeprefix("ai-workspace/")).read_text(encoding="utf-8")
    start, stop, value = locate(css, ".card", "padding")
    changed = css[:start] + ("20" if value != "20" else "21") + css[stop:]
    verify_tokens(css, changed)
    for invalid in (changed+"/* unauthorized */", changed+".card{padding:22px}"):
        try:
            verify_tokens(css, invalid)
        except RuntimeError:
            pass
        else:
            raise RuntimeError("R&D guard accepted unauthorized change")
    print("PASS actual stylesheet token validation and negative controls")
    print("PASS acceptance inventory and AI Workspace repository boundary")
    checks = [c for r in audit["requirements"] for c in r["checkpoints"]]
    count = sum(c["status"] == "IMPLEMENTED" for c in checks)
    print(f"DEVELOPMENT INVENTORY: {count}/{len(checks)} checkpoints ({100*count/len(checks):.1f}%), not release acceptance")
    print("RELEASE BLOCKED: incomplete functionality and live acceptance")
    if args.require_release:
        raise SystemExit(1)
