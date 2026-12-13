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
set +e
vendor/bin/phpunit -c "$plugin/phpunit.xml" --testsuite "$component"_testsuite \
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
