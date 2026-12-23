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

if [ $result -ne 0 ]; then
    echo '--- What the app said'
    tail -n 80 screens/app.log
    echo '--- What was on screen'
    adb shell uiautomator dump /sdcard/ui.xml > /dev/null
    adb shell cat /sdcard/ui.xml | grep -oE '(text|resource-id|content-desc)="[^"]+"' | tail -n 60
fi

exit $result
