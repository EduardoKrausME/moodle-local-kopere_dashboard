#!/usr/bin/env bash
set -euo pipefail
component="$1"
plugin="$2"
profile="$3"
reports="$GITHUB_WORKSPACE/reports"
cd "$GITHUB_WORKSPACE/moodle"
test -f phpunit.xml
test -f "$plugin/phpunit.xml"
vendor/bin/phpunit --list-suites > "$reports/$component-suites.txt"
grep -F "$component"_testsuite "$reports/$component-suites.txt"
vendor/bin/phpunit -c "$plugin/phpunit.xml" --testsuite "$component"_testsuite \
  --list-tests > "$reports/$component-discovered.txt"
# Explicitly trace the installed component, not PCOV’s auto-detected source directory.
set +e
php -d pcov.enabled=1 -d "pcov.directory=$plugin" vendor/bin/phpunit -c "$plugin/phpunit.xml" --testsuite "$component"_testsuite \
  --fail-on-warning --fail-on-risky --fail-on-incomplete \
  --log-junit "$reports/$component-junit.xml" \
  --coverage-clover "$reports/$component-clover.xml" \
  --coverage-html "$reports/$component-coverage"
result=$?
set -e
allow=()
if [[ "$component" == koperedashboard_corporate ]]; then
  case "$profile" in
    certificates|complete) ;;
    *) allow+=(--allow-skip certificate_service_test::test_optional_native_provider) ;;
  esac
  case "$profile" in
    financial|complete) ;;
    *) allow+=(--allow-skip payment_service_test::test_integrated_gateway_lifecycle) ;;
  esac
fi
python3 "$plugin/ci/verify-test-results.py" --manifest "$plugin/ci/test-inventory.json" \
  --tests "$plugin/tests" --discovered "$reports/$component-discovered.txt" \
  --junit "$reports/$component-junit.xml" "${allow[@]}" | tee "$reports/$component-summary.json"
test "$result" -eq 0
test -s "$reports/$component-clover.xml"
# A generated file is not evidence of coverage unless production statements were traced.
python3 - "$reports/$component-clover.xml" <<'PY' | tee "$reports/$component-coverage-summary.json"
import json
import sys
import xml.etree.ElementTree as ET

metrics = ET.parse(sys.argv[1]).getroot().find("project/metrics")
if metrics is None:
    raise SystemExit("Missing Clover project metrics")
statements = int(metrics.attrib["statements"])
covered = int(metrics.attrib["coveredstatements"])
methods = int(metrics.attrib["methods"])
coveredmethods = int(metrics.attrib["coveredmethods"])
print(json.dumps({
    "statements": statements,
    "coveredstatements": covered,
    "statementcoverage_percent": round(100 * covered / statements, 2) if statements else 0,
    "methods": methods,
    "coveredmethods": coveredmethods,
    "methodcoverage_percent": round(100 * coveredmethods / methods, 2) if methods else 0,
}, indent=2))
if not 0 < covered <= statements or not 0 <= coveredmethods <= methods:
    raise SystemExit("Clover did not record valid production coverage")
PY
