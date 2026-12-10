#!/usr/bin/env bash
set -Eeuo pipefail
umask 0077
[[ $EUID == 0 ]] || { echo 'Run as root.' >&2; exit 1; }
HERE=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)
cd "$HERE"
if [[ -f SHA256SUMS ]]; then sha256sum -c <(sed 's/\r$//' SHA256SUMS); fi
exec python3 -B "$HERE/audio-memory.py"
