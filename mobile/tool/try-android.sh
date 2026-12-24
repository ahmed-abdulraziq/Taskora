#!/usr/bin/env bash
# Tries the app on the emulator that is already up (mobile-android.yml):
# first that the release APK opens and stays open, then the main path
# against this machine's Taskora, which Android sees at 10.0.2.2, then
# clocking in by GPS, with the server over the cable.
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
# question about them stays on top of it. Granting it to an app that isn't
# there yet doesn't fail, so this waits to see it.
(
    for _ in $(seq 600); do
        if adb shell pm list packages "$app" | grep -q "$app" &&
            adb shell pm grant "$app" android.permission.POST_NOTIFICATIONS; then
            echo 'Notifications allowed'
            break
        fi
        sleep 0.5
    done
) &

cd mobile || exit 1
flutter test integration_test/app_test.dart --reporter expanded
result=$?
adb pull "$photos" ../screens
# The next test is another app to Android, and can't write over these.
adb shell rm -rf "$photos"

# Stands in Cairo, where the test looks for it. The phone hears of its
# place again and again, as from a real GPS.
adb reverse tcp:8000 tcp:8123
adb shell cmd location set-location-enabled true
adb emu geo fix 31.2357 30.0444
(
    for _ in $(seq 600); do
        for permission in POST_NOTIFICATIONS ACCESS_COARSE_LOCATION ACCESS_FINE_LOCATION; do
            adb shell pm grant "$app" "android.permission.$permission" \
                > /dev/null 2>&1
        done
        adb emu geo fix 31.2357 30.0444 > /dev/null 2>&1
        sleep 1
    done
) &
moving=$!

# Google's own question about better accuracy: yes, as a person would.
(
    for _ in $(seq 200); do
        adb shell uiautomator dump /sdcard/ui.xml > /dev/null 2>&1
        ui=$(adb shell cat /sdcard/ui.xml 2> /dev/null | tr '>' '\n' \
            | grep 'package="com.google.android.gms"')

        if [ -n "$ui" ]; then
            echo '--- Google asks'
            echo "$ui" | grep -oE ' text="[^"]+"'
            read -r left top right bottom < <(
                echo "$ui" | grep -E ' text="(OK|Turn on|Yes|Agree)"' | head -n 1 \
                    | grep -oE 'bounds="[^"]+"' | grep -oE '[0-9]+' | tr '\n' ' '
            )
            [ -n "${bottom:-}" ] && adb shell input tap \
                $(((left + right) / 2)) $(((top + bottom) / 2))
        fi

        sleep 2
    done
) &
answering=$!
flutter test integration_test/place_test.dart --reporter expanded || result=1
kill "$moving" "$answering"
adb pull "$photos" ../screens

if [ $result -ne 0 ]; then
    echo '--- What the app said'
    adb logcat -d -s flutter:V AndroidRuntime:E Geolocator:V FlutterGeolocator:V | tail -n 80
    adb shell dumpsys location | head -n 60
    adb shell dumpsys window | grep -E 'mCurrentFocus|mFocusedApp'
fi

exit $result
