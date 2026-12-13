#!/usr/bin/env bash
set -euo pipefail
# Dependency acquisition finishes before invoking this script. Deny external traffic for the runner UID.
rule=(-m owner --uid-owner "$(id -u)" '!' -o lo -j REJECT)
sudo iptables -I OUTPUT 1 "${rule[@]}"
trap 'sudo iptables -D OUTPUT "${rule[@]}"; sudo ip6tables -D OUTPUT "${rule[@]}" || true' EXIT
sudo ip6tables -I OUTPUT 1 "${rule[@]}"
"$@"
