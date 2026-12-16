#!/bin/bash
# Build ohne Signierung für CI; Fehler werden als GitHub-Annotationen ausgegeben.
set -o pipefail
# $1 Ziel, $2 Konfiguration (Debug|Release), $3 Signierung (none|adhoc – ad hoc signiert inkl. Entitlements/Sandbox)
CONF="${2:-Debug}"
if [ "${3:-none}" = "adhoc" ]; then SIGN=(CODE_SIGN_IDENTITY=- CODE_SIGN_STYLE=Manual DEVELOPMENT_TEAM=); else SIGN=(CODE_SIGNING_ALLOWED=NO CODE_SIGNING_REQUIRED=NO); fi
xcodebuild -project CRMini.xcodeproj -scheme CRMini -configuration "$CONF" -destination "$1" -derivedDataPath build/dd \
  "${SIGN[@]}" build > build.log 2>&1
code=$?
grep -E "error:|BUILD (SUCCEEDED|FAILED)" build.log | sort -u | head -80
if ! grep -q "BUILD SUCCEEDED" build.log; then
  grep -E "error:" build.log | sort -u | head -60 | while IFS= read -r l; do echo "::error::$l"; done
  exit 1
fi
grep -E "warning:" build.log | grep -v "appintents\|Metadata extraction" | sort -u | head -30 | while IFS= read -r l; do echo "::warning::$l"; done
exit 0
