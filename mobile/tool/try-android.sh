#!/usr/bin/env bash
# Tries the app on the emulator that is already up (mobile-android.yml):
# first that the release APK opens and stays open, then the main path
# against this machine's Taskora, which Android sees at 10.0.2.2.
set -uo pipefail

app=app.taskora.mobile
photos=/storage/emulated/0/Download/taskora-screens
mkdir -p screens

adb install -r taskora.apk
adb logcat -c
adb shell am start -W -n "$app/.MainActivity"
sleep 15
adb exec-out screencap -p > screens/00-release.png

if ! adb shell pidof "$app"; then
    echo '--- The release app did not stay open'
    adb logcat -d -s flutter:V AndroidRuntime:E | tail -n 80
    exit 1
fi

adb shell uiautomator dump /sdcard/ui.xml > /dev/null
echo '--- What the release app shows'
adb shell cat /sdcard/ui.xml | grep -oE '(text|content-desc)="[^"]+"'
adb uninstall "$app"

# Allow notifications as soon as the test's app is in, or Android's
# question about them stays on top of it.
(
    for _ in $(seq 600); do
        adb shell pm grant "$app" android.permission.POST_NOTIFICATIONS \
            > /dev/null 2>&1 && echo 'Notifications allowed' && break
        sleep 1
    done
) &

cd mobile || exit 1
flutter test integration_test/app_test.dart --reporter expanded
result=$?
adb pull "$photos" ../screens

if [ $result -ne 0 ]; then
    echo '--- What the app said'
    adb logcat -d -s flutter:V AndroidRuntime:E | tail -n 80
fi

exit $result
