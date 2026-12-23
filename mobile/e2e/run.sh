#!/usr/bin/env bash
# Runs the main path on the emulator that is already up. The app reaches
# this machine's Taskora at 10.0.2.2, Android's name for its host.
set -uo pipefail

mkdir -p screens
adb install -r taskora.apk
maestro test mobile/e2e/main.yaml --test-output-dir screens
result=$?

adb exec-out screencap -p > screens/last.png
adb logcat -d -s ReactNativeJS:V AndroidRuntime:E > screens/app.log
exit $result
