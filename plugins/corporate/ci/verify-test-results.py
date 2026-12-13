#!/usr/bin/env python3
"""Check source inventory, discovery and actual JUnit results."""
import argparse
import json
import pathlib
import re
import sys
import xml.etree.ElementTree as ET

p = argparse.ArgumentParser()
for arg in ("manifest", "tests", "discovered", "junit"):
    p.add_argument("--" + arg, type=pathlib.Path, required=True)
p.add_argument("--allow-skip", action="append", default=[])
a = p.parse_args()
baseline = json.loads(a.manifest.read_text())
exact_baseline = set(json.loads(a.manifest.with_name("test-baseline.json").read_text()))
current = set()
counts = {}
for path in a.tests.glob("*_test.php"):
    methods = re.findall(r"\bfunction\s+(test_\w+)\s*\(", path.read_text())
    counts[path.stem] = len(methods)
    current.update(f"{path.stem}::{m}" for m in methods)
discovered = set("::".join(pair) for pair in re.findall(
    r"(\w+_test)::(test_\w+)", a.discovered.read_text()))
cases = list(ET.parse(a.junit).getroot().iter("testcase"))
executed, skipped, failed = set(), set(), set()
for case in cases:
    cls = case.get("class", case.get("classname", "")).split("\\")[-1].split(".")[-1]
    match = re.search(r"(test_\w+)", case.get("name", ""))
    if not match:
        continue
    key = f"{cls}::{match.group(1)}"
    executed.add(key)
    if case.find("skipped") is not None:
        skipped.add(key)
    if case.find("failure") is not None or case.find("error") is not None:
        failed.add(key)
errors = {
    "removed_methods": sorted(exact_baseline - current),
    "reduced_inventory": {k: v for k, v in baseline.items() if counts.get(k, 0) < v},
    "undiscovered": sorted(current - discovered),
    "not_in_junit": sorted(current - executed),
    "unexpected_skips": sorted(skipped - set(a.allow_skip)),
    "failed": sorted(failed),
}
print(json.dumps({"baseline": sum(baseline.values()), "source": len(current),
    "discovered": len(discovered), "junit_methods": len(executed),
    "cases": len(cases), "assertions": sum(int(c.get("assertions", "0")) for c in cases),
    "skipped_methods": sorted(skipped), **errors}, indent=2))
if not cases or len(exact_baseline) != sum(baseline.values()) or any(errors.values()):
    sys.exit(1)
