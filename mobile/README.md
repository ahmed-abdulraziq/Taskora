# Taskora for phones

The Android and iPhone app (Phase 7), made with Flutter. It talks to
`/api/v1` only, so anything it can do, any other client can too.

What it has: today's tasks and meetings, My Tasks, projects, tasks with
comments with pictures and files, the timer (the same one as on the web), chat,
meetings with a Join button, notifications, the week's timesheet, and
from the ERP attendance, leave and payslips. Arabic and English, light
and dark.

## تجربة التطبيق على موبايلك

**أسهل طريقة (أندرويد، من غير تثبيت أي حاجة على اللابتوب):** من تبويب Actions على GitHub افتح `mobile-android`، وآخر تشغيل ناجح فيه ملف `taskora-android`. نزّله وفك الضغط وثبّت الـ APK على الموبايل. ده للتجربة بس، مش للمتجر.

**من الكود:** محتاج [Flutter](https://docs.flutter.dev/get-started/install) (نسخة 3.50 أو أحدث) و Android Studio، والموبايل متوصل بـ USB ومفعّل عليه USB debugging:

```bash
cd mobile
flutter run
```

في الحالتين التطبيق محتاج سيرفر يوصله:

1. شغّل السيرفر من فولدر المشروع، والموبايل واللابتوب على نفس الواي فاي:

    ```bash
    php artisan serve --host 0.0.0.0 --port 8000
    ```

2. اعرف عنوان اللابتوب على الشبكة: `ipconfig` على ويندوز، وخد سطر IPv4 (مثلًا `192.168.1.5`).
3. التطبيق هيسأل عن عنوان الخادم: اكتب `192.168.1.5:8000`، وبعدها سجّل دخول بأي حساب، مثلًا `member@taskora.test` وكلمة المرور `password`.

لو الموبايل مش شايف السيرفر، غالبًا جدار حماية ويندوز مانع PHP: اسمح له على الشبكات الخاصة.

نسخة الآيفون بتتبني على جهاز ماك بس (Xcode)، ومحتاجة حساب Apple Developer علشان تتثبت.

## How it is put together

| Path               | What is there                                                           |
| ------------------ | ----------------------------------------------------------------------- |
| `lib/screens`      | The screens; `lib/router.dart` gives each its address                   |
| `lib/features`     | What screens share: task rows, the timer, comments, the composer, files |
| `lib/core`         | Session, language, theme, the answers' cache, live updates, push        |
| `lib/ui`           | The kit: buttons, fields, sheets, rows                                  |
| `lib/api`          | The client and the API's types                                          |
| `words`            | Words only the phone needs (`mobile.*`)                                 |
| `assets/words`     | All the words the app uses, made by a script; don't edit                |
| `integration_test` | The main path and clocking in by GPS, against a real server            |

- **Words.** Both apps say the same: `npm run mobile:words`, from the
  repository's root, brings the web's words in. Run it after changing
  them or using a new section. A test fails if they are out of date, if a
  screen asks for a word that is missing, or if one is in only one
  language.
- **Direction.** The app takes its direction from its own language, not
  the phone's: changing it turns the screen around at once. Use `start`
  and `end`, never `left` and `right`.
- **Server.** `--dart-define=TASKORA_SERVER=https://…` is the address the
  app opens with. Left out, it asks. People can change it from the
  sign-in screen. Only addresses on the local network go without HTTPS.
- **Sign-in.** Email and password in the app; Google, Microsoft and
  passkeys on the server's own page, in the browser. The page gives the
  app a code that is good once, for two minutes, and only with a secret
  the app kept (PKCE).
- **Offline.** The last answers are kept on the phone for a week and
  show with no signal. Changes need a signal: they fail and say so.
- **Live updates** use Reverb when the server runs it; otherwise open
  screens ask again every 20 seconds.
- **The token** is in the phone's keychain, and goes only to the server
  it came from. Signing out revokes it.

## Checks

```bash
dart format --set-exit-if-changed lib test integration_test
flutter analyze
flutter test
```

GitHub runs these for every change here (`mobile.yml`). When the app
changes, `mobile-android.yml` also builds it, tries the main path on an
emulator and checks that the iPhone project builds. To try the main path
yourself, with an emulator open and the demo data on port 8123:

```bash
php artisan serve --port 8123
flutter test integration_test/app_test.dart
```

## Push notifications

While the app runs it shows new messages, mentions and reminders itself:
at once with live updates on (Reverb), and otherwise within 20 seconds,
or a minute with another app in front. Once the phone has closed the app
only pushes can, and they are off until these are done once:

1. Make a project in the [Firebase console](https://console.firebase.google.com)
   (free), and add an Android app and an iPhone app, both named
   `app.taskora.mobile`.
2. Copy `firebase.example.json` to `firebase.json` and fill it in from
   Project settings > General. Then build with
   `--dart-define-from-file=firebase.json`. These values are public ones,
   but the file stays out of git. For the builds on GitHub, put the
   file's text in a repository variable named `FIREBASE_JSON`
   (Settings > Secrets and variables > Actions > Variables).
3. iPhone: in Project settings > Cloud Messaging, upload an APNs key from
   the Apple Developer account.
4. On the server: Project settings > Service accounts > Generate new
   private key. Keep that file outside the code, put its full path in
   `FIREBASE_CREDENTIALS`, and set `TASKORA_PUSH=true`. This one is
   secret.

What is sent is the title, a line of text and the ids the app needs to
open the right screen. A phone without the app is forgotten by itself.

## Trying new builds without signing in again

Android only installs a build over another one signed with the same key,
and GitHub makes a new debug key for every run unless it is given one.
Once, on your own computer:

```bash
keytool -genkeypair -keystore debug.keystore -storepass android -keypass android \
  -alias androiddebugkey -dname "CN=Android Debug,O=Android,C=US" \
  -keyalg RSA -keysize 2048 -validity 10000
base64 -w0 debug.keystore
```

Put that line in a repository secret named `ANDROID_DEBUG_KEYSTORE`, and
keep the file. It is only for trying the app; the stores' key below is
another one.

## Stores

Needs a Google Play Console account (one payment) and an Apple Developer
account (yearly).

- **Android.** Make a key once, with `keytool -genkey -v -keystore
  taskora.jks -keyalg RSA -keysize 2048 -validity 10000 -alias taskora`,
  and keep it safe. Then write `android/key.properties`:

    ```properties
    storeFile=/full/path/to/taskora.jks
    storePassword=...
    keyAlias=taskora
    keyPassword=...
    ```

    `flutter build appbundle --dart-define=TASKORA_SERVER=https://… --dart-define-from-file=firebase.json`
    makes the file to upload. Neither the key nor `key.properties` goes in
    git. Without them a release is signed with the debug key, for trying
    only.

- **iPhone.** On a Mac, choose the team in Xcode once
  (`ios/Runner.xcworkspace`), then `flutter build ipa` with the same
  options.

Raise `version` in `pubspec.yaml` for each release. Deleting an account
from inside the app, which both stores ask for, is in Settings.
