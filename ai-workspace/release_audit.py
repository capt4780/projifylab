#!/usr/bin/env python3
"""Validate audit inventory and protect unrelated Utilities paths in CI."""
import argparse
import json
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
    return data

def boundary():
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
    print("PASS acceptance inventory and AI Workspace repository boundary")
    print("RELEASE BLOCKED: incomplete functionality and live acceptance")
    if args.require_release:
        raise SystemExit(1)
