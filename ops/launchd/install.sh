#!/bin/bash
# Install (or reinstall) the Desk's 15-minute collect + push job.  Undo with: ops/launchd/install.sh --uninstall
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
DEST="$HOME/Library/LaunchAgents/com.blockdesk.desk-collect.plist"
launchctl bootout "gui/$(id -u)/com.blockdesk.desk-collect" 2>/dev/null || true
if [ "${1:-}" = "--uninstall" ]; then rm -f "$DEST"; echo "Removed."; exit 0; fi
mkdir -p "$ROOT/logs"
sed "s#__ROOT__#$ROOT#g" "$ROOT/ops/launchd/com.blockdesk.desk-collect.plist" > "$DEST"
launchctl bootstrap "gui/$(id -u)" "$DEST"
echo "Installed: runs every 15 min. Logs in $ROOT/logs/"
