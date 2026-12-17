# Taskora

A free, multi-company work platform: projects and tasks, time tracking,
meetings, files and internal chat, in **Arabic (RTL)** and **English (LTR)**.

This repository is the web app and the API for the future mobile app.

| Layer     | Stack                                                          |
| --------- | -------------------------------------------------------------- |
| Backend   | Laravel 13, PHP 8.3+, Fortify (auth), Sanctum (API tokens)     |
| Frontend  | Inertia 3, React 19, TypeScript, Tailwind CSS 4, shadcn/ui     |
| Languages | i18next (UI), `lang/ar` + `lang/en` (Laravel)                  |
| Database  | MySQL (local, via Laragon); SQLite in CI and tests             |
| Quality   | Pest, Vitest, Pint, PHPStan (Larastan), Oxlint, GitHub Actions |

## تشغيل المشروع على Laragon (Windows)

المتطلبات: Laragon فيه **PHP 8.3 أو أحدث** و MySQL، و **Node.js 22** أو أحدث.

1. اسحب المشروع جوه `C:\laragon\www\Taskora` (من Terminal بتاع Laragon):

    ```bash
    cd C:\laragon\www
    git clone https://github.com/ahmed-abdulraziq/Taskora.git
    cd Taskora
    ```

2. اعمل قاعدة بيانات اسمها `taskora` في MySQL (من Laragon: Database، أو HeidiSQL).

3. نزّل الحزم وجهّز الإعدادات:

    ```bash
    composer install
    copy .env.example .env
    php artisan key:generate
    php artisan migrate
    npm install
    ```

    الـ `.env.example` جاهز لـ Laragon: `DB_DATABASE=taskora` و `DB_USERNAME=root` من غير باسورد، و `APP_URL=http://taskora.test`.

4. شغّل الواجهة:

    ```bash
    npm run dev
    ```

    وسيب الـ Terminal ده مفتوح. أو `npm run build` مرة واحدة لو مش هتعدّل في الواجهة.

5. اعمل **Reload** لـ Laragon (أو Stop ثم Start All) عشان يعمل الدومين `taskora.test`، وافتح http://taskora.test

ملاحظات:

- رابط تأكيد الإيميل بعد التسجيل بيتكتب في `storage/logs/laravel.log` لأن `MAIL_MAILER=log`. افتحه من هناك، أو غيّر إعدادات الإيميل في `.env`.
- الاختبارات: `php artisan test` للـ backend و `npm test` للواجهة. وكل الفحوصات مرة واحدة: `composer ci:check`.

## Project layout

```
app/
├── Domain/                 Business logic, one module per area
│   ├── Shared/             Cross-cutting pieces (Locale enum, UpdateUserLocale action)
│   ├── Workspaces/         Companies, members, roles          (Phase 1)
│   ├── Projects/           Projects                           (Phase 2)
│   ├── Tasks/              Tasks, statuses, assignees         (Phase 2)
│   ├── TimeTracking/       Timers and time entries            (Phase 3)
│   ├── Collaboration/      Comments, files, chat
│   ├── Calendar/           Calendar and events
│   ├── Meetings/           Meetings, Microsoft Teams
│   └── Reports/            Reports and exports
│       └── each module has Models/ Actions/ Policies/ Events/
├── Http/
│   ├── Controllers/        Web (Inertia) controllers
│   │   └── Api/V1/         API controllers for the mobile app
│   ├── Middleware/SetLocale.php
│   └── Resources/V1/       API JSON shapes
resources/js/
├── i18n/                   i18next setup and the ar/en translation files
├── components/             App components (components/ui = shadcn/ui)
├── layouts/  pages/  hooks/  lib/
routes/web.php  routes/api.php  routes/settings.php
```

### Rules

- **No business logic in controllers.** A controller validates input, calls an
  Action in `app/Domain/<Module>/Actions`, and returns a response. The web
  controller and the API controller call the **same** Action. Example:
  `UpdateUserLocale` is used by `LocaleController` (web) and
  `Api\V1\MeController` (API).
- **API first.** Everything the web app does is also reachable under
  `/api/v1`, authenticated with Sanctum tokens.
- **Every UI string is translated.** Add the key to both
  `resources/js/i18n/locales/ar.json` and `en.json` and use `t('key')`. The
  lint rule `i18next/no-literal-string` fails the build on raw JSX text, and
  a Vitest test checks both files have the same keys.
- **Logical Tailwind utilities only:** `ms-* me-* ps-* pe-* start-* end-*
  text-start text-end border-s border-e rounded-s rounded-e`, never
  `ml/mr/pl/pr/left/right`. `npm run check:rtl` enforces it.

## Languages and direction

The server picks the language for each request (`app/Http/Middleware/SetLocale.php`):
the user's saved choice, then the `locale` cookie, then the browser's
`Accept-Language`, then `APP_LOCALE` (Arabic by default). It renders
`<html lang dir>` and shares `locale` and `direction` with the page.

The language button (`components/language-switcher.tsx`) flips the page in
place, with no reload, and saves the choice (`POST /locale`).

## API v1

| Method | Path                 | Auth  | Purpose                                  |
| ------ | -------------------- | ----- | ---------------------------------------- |
| GET    | `/api/v1/ping`       | none  | Health check                             |
| POST   | `/api/v1/auth/token` | none  | Email + password + `device_name` → token |
| DELETE | `/api/v1/auth/token` | token | Revoke the current token                 |
| GET    | `/api/v1/me`         | token | The signed-in user                       |
| PATCH  | `/api/v1/me/locale`  | token | Save the interface language              |

Send `Authorization: Bearer <token>` and `Accept-Language: ar` or `en`.

## Scripts

| Command             | What it does                                                    |
| ------------------- | --------------------------------------------------------------- |
| `composer dev`      | Laravel server, queue, logs and Vite together (outside Laragon) |
| `npm run dev`       | Vite dev server                                                 |
| `npm run build`     | Production build of the frontend                                |
| `php artisan test`  | Pest + PHPUnit tests                                            |
| `npm test`          | Vitest tests                                                    |
| `npm run check`     | Format, lint (incl. the translation rule)                       |
| `npm run check:rtl` | Physical left/right utility check                               |
| `composer ci:check` | Everything CI runs                                              |
