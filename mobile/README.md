# Taskora for phones

The Android and iPhone app (Phase 7), made with React Native, Expo and
TypeScript. It talks to `/api/v1` only, so anything it can do, any other
client can too.

What it has: today's tasks and meetings, My Tasks, projects, tasks with
comments and photos, the timer (the same one as on the web), chat,
meetings with a Join button, notifications, the week's timesheet, and
from the ERP attendance, leave and payslips. Arabic and English, light
and dark.

## تجربة التطبيق على موبايلك

محتاج Node 22 أو أحدث، وتطبيق **Expo Go** على الموبايل (من Google Play أو App Store)، والموبايل واللابتوب على نفس الواي فاي.

1. شغّل السيرفر بحيث الموبايل يوصله (من فولدر المشروع):

    ```bash
    php artisan serve --host 0.0.0.0 --port 8000
    ```

2. اعرف عنوان اللابتوب على الشبكة: `ipconfig` على ويندوز، وخد سطر IPv4 (مثلًا `192.168.1.5`).
3. شغّل التطبيق:

    ```bash
    cd mobile
    npm install
    npx expo start
    ```

4. افتح الـ QR من Expo Go (أو من كاميرا الآيفون).
5. التطبيق هيسأل عن عنوان الخادم: اكتب `192.168.1.5:8000`، وبعدها سجّل دخول بأي حساب، مثلًا `member@taskora.test` وكلمة المرور `password`.

لو الموبايل مش شايف السيرفر، غالبًا جدار حماية ويندوز مانع PHP: اسمح له على الشبكات الخاصة.

**ملف تثبيت أندرويد من غير Expo Go:** من تبويب Actions على GitHub افتح `mobile-android`، وآخر تشغيل ناجح فيه ملف `taskora-android` (APK). ده للتجربة بس، مش للمتجر.

## How it is put together

| Path           | What is there                                                                 |
| -------------- | ----------------------------------------------------------------------------- |
| `src/app`      | The screens; the file's path is the screen's address (Expo Router)            |
| `src/features` | What screens share: task rows, the timer, comments, the composer, files       |
| `src/lib`      | Session, language, theme, requests and their cache, live updates, push        |
| `src/ui`       | The kit: buttons, fields, sheets, rows                                        |
| `src/api`      | The client and the API's types                                                |
| `src/i18n`     | Words only the phone needs (`mobile.*`). The rest are the web app's own files |
| `e2e`          | The main path on an Android emulator ([Maestro](https://maestro.mobile.dev))  |

- **Words.** `src/i18n/index.ts` loads `resources/js/i18n/locales`, so
  both apps say the same. A test fails if a screen asks for a word that
  is missing, or if one is in only one language.
- **Direction.** The app sets its direction from its own language, not
  the phone's, on its root view: changing the language turns the screen
  around at once, with no restart. Use `start` and `end` in styles,
  never `left` and `right`.
- **Server.** `EXPO_PUBLIC_SERVER_URL` is the address the app opens with.
  Left empty, it asks. People can change it from the sign-in screen.
- **Offline.** The last answers are kept on the phone for a week and
  show with no signal. Changes need a signal: they fail and say so.
- **Live updates** use Reverb when the server runs it; otherwise open
  screens ask again every 20 seconds.
- **The token** is in the phone's keychain, and goes only to the server
  it came from. Signing out revokes it.

## Checks

```bash
npm run types:check && npm run lint && npm test
```

GitHub runs these for every change here (`mobile.yml`), and builds the
Android app and runs `e2e/main.yaml` on an emulator when the native side
changes (`mobile-android.yml`).

## Push notifications

Off until these are done once:

1. Make a free account at [expo.dev](https://expo.dev), then run
   `npx eas-cli init` in `mobile/`. Put the project's id in
   `EAS_PROJECT_ID` when building.
2. Android: make a Firebase project with an Android app named
   `app.taskora.mobile`, download `google-services.json`, and give its
   path in `GOOGLE_SERVICES_JSON` when building. Then upload the
   Firebase service account key with `npx eas-cli credentials`.
3. iPhone: `npx eas-cli credentials` makes the key, with an Apple
   Developer account.
4. On the server, set `TASKORA_PUSH=true`. `EXPO_ACCESS_TOKEN` is only
   needed if the Expo project has "enhanced security" on.

Neither file belongs in git. Notifications go through Expo's push
service; what is sent is the title, a line of text and the ids the app
needs to open the right screen. Expo Go doesn't receive them: use a
build. A phone that is no longer registered is forgotten by itself.

## Stores

`npx eas-cli build --platform all --profile production`, then
`npx eas-cli submit`. Needs a Google Play Console account (one payment)
and an Apple Developer account (yearly). Deleting an account from inside
the app, which Apple asks for, is in Settings.

Never set `TASKORA_ALLOW_HTTP` for a store build.
