#!/usr/bin/env bash
set -euo pipefail
# Run Moodle under an unprivileged dedicated UID, not the GitHub runner UID.
# The runner can still communicate with GitHub and upload artifacts.
testuser=moodle-ci-test
if ! id "$testuser" >/dev/null 2>&1; then
  sudo useradd -m -s /bin/bash "$testuser"
  sudo chmod o+x "$HOME" "$(dirname "$GITHUB_WORKSPACE")" "$GITHUB_WORKSPACE"
  sudo chown -R "$testuser" "$GITHUB_WORKSPACE/moodle" "$GITHUB_WORKSPACE/moodledata" "$GITHUB_WORKSPACE/reports"
fi
rule=(-m owner --uid-owner "$(id -u "$testuser")" '!' -o lo -j REJECT)
sudo iptables -I OUTPUT 1 "${rule[@]}"
trap 'sudo iptables -D OUTPUT "${rule[@]}"; sudo ip6tables -D OUTPUT "${rule[@]}" || true' EXIT
sudo ip6tables -I OUTPUT 1 "${rule[@]}"
# Deliberately pass no GitHub or gateway secrets to the isolated test process.
sudo -u "$testuser" env -i HOME="/home/$testuser" PATH="$PATH" \
  GITHUB_WORKSPACE="$GITHUB_WORKSPACE" MOODLE_PUBLIC="$MOODLE_PUBLIC" PROFILE="$PROFILE" \
  GITHUB_ACTIONS=true CI=true LANG=C.UTF-8 "$@"
