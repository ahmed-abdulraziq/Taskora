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
│   ├── Companies/          Companies, members, roles, invitations, departments, limits
│   ├── Identity/           Sign in with Google / Microsoft, linked accounts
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
│   ├── Middleware/         SetLocale, SetCurrentCompany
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

## Companies (workspaces)

Every workspace is a company, all in one database. Company pages live under
the company's slug: `/acme/dashboard`, `/acme/members`, `/acme/departments`,
`/acme/company` (settings). `/dashboard` opens the company used last, or
onboarding (create a company or accept an invitation) when there is none.

- **Isolation.** `SetCurrentCompany` checks the user is an active member (a
  404 otherwise) and sets `CurrentCompany`. Models that `use BelongsToCompany`
  (departments, invitations, and later projects, tasks...) get a global scope
  on `company_id`, are filled with the current company on create, and refuse
  to be saved into another one. Nested routes use `scopeBindings()`, so an id
  from another company is a 404. Queued jobs take the company id and run
  through the `ScopedToCompany` job middleware.
- **Roles.** Owner, Admin, Manager, Member, Guest per company
  (`CompanyRole`), each with a list of `CompanyPermission`s that the
  `CompanyPolicy` checks. Project roles (Lead, Member, Viewer) are in
  `ProjectRole`, for Phase 2. Rules about a specific person (an Admin can't
  touch the Owner, a company keeps at least one Owner, no loops in the
  reporting line) live in the Actions.
- **Invitations** are emailed, valid for 7 days, and stored as a hash.
- **Usage limits** are in the `plan_limits` table (one "free" plan: members,
  projects, departments, storage, file size). A company can get higher
  limits through `companies.limit_overrides`. The number of companies one
  person can own is `TASKORA_MAX_COMPANIES_PER_USER` (3).
- **Abuse protection.** Email must be verified before creating or joining a
  company. Rate limits on sign-up, login, invitations, company creation,
  social sign-in and the API (numbers in `config/taskora.php`). Cloudflare
  Turnstile on sign-up once `TURNSTILE_SITE_KEY` and `TURNSTILE_SECRET_KEY`
  are set.

## Sign in with Google and Microsoft

Each button appears only when its keys are in `.env`, so nothing breaks
before the apps exist. A first Google sign-in creates the account (name,
email, photo, already verified). Google with the email of an existing
account links to it. Microsoft never takes over an existing account by
email (Microsoft doesn't always verify emails); those users sign in with
their password and connect Microsoft from **Settings > Connected accounts**,
where any account can be connected or disconnected, as long as one way to
sign in is left. People who signed up with Google or Microsoft can set a
password from **Settings > Security**.

### إعداد Google

1. من [Google Cloud Console](https://console.cloud.google.com/) اعمل مشروع.
2. **APIs & Services > OAuth consent screen**: نوع External، اسم Taskora، الإيميل، واللوجو. الصلاحيات: `openid` و `email` و `profile` بس.
3. **Credentials > Create credentials > OAuth client ID**: النوع Web application.
    - Authorized JavaScript origins: `http://taskora.test` (ولما ترفع: الدومين الحقيقي)
    - Authorized redirect URIs: `http://taskora.test/auth/google/callback`
4. انسخ القيم في `.env`:

    ```
    GOOGLE_CLIENT_ID=...
    GOOGLE_CLIENT_SECRET=...
    ```

5. وهو في وضع Testing بيدخل بس الـ test users اللي ضفتهم. قبل الإطلاق اعمل **Publish app**.

### إعداد Microsoft

1. من [Microsoft Entra admin center](https://entra.microsoft.com/) > **App registrations > New registration**.
2. Supported account types: **Accounts in any organizational directory and personal Microsoft accounts**.
3. Redirect URI: النوع Web، والقيمة `http://taskora.test/auth/microsoft/callback`.
4. **Certificates & secrets > New client secret**، وانسخ الـ Value (مش الـ Secret ID).
5. في `.env`:

    ```
    MICROSOFT_CLIENT_ID=...      # Application (client) ID
    MICROSOFT_CLIENT_SECRET=...
    MICROSOFT_TENANT=common
    ```

    الـ secret بينتهي (أقصاه سنتين)، فحط تذكير تجدده.

### Cloudflare Turnstile (اختياري)

من لوحة Cloudflare > Turnstile اعمل widget للدومين، وحط `TURNSTILE_SITE_KEY` و `TURNSTILE_SECRET_KEY` في `.env`. من غيرهم صفحة التسجيل بتشتغل من غير CAPTCHA.

## Languages and direction

The server picks the language for each request (`app/Http/Middleware/SetLocale.php`):
the user's saved choice, then the `locale` cookie, then the browser's
`Accept-Language`, then `APP_LOCALE` (Arabic by default). It renders
`<html lang dir>` and shares `locale` and `direction` with the page.

The language button (`components/language-switcher.tsx`) flips the page in
place, with no reload, and saves the choice (`POST /locale`).

## API v1

| Method | Path                  | Auth                | Purpose                                         |
| ------ | --------------------- | ------------------- | ----------------------------------------------- |
| GET    | `/api/v1/ping`        | none                | Health check                                    |
| POST   | `/api/v1/auth/token`  | none                | Email + password + `device_name` → token        |
| DELETE | `/api/v1/auth/token`  | token               | Revoke the current token                        |
| GET    | `/api/v1/me`          | token               | The signed-in user                              |
| PATCH  | `/api/v1/me/locale`   | token               | Save the interface language                     |
| GET    | `/api/v1/companies`   | token               | The user's companies, with role and permissions |
| POST   | `/api/v1/companies`   | token               | Register a company (verified email)             |
| GET    | `/api/v1/company`     | token + `X-Company` | The current company                             |
| GET    | `/api/v1/members`     | token + `X-Company` | Members (cursor pagination)                     |
| POST   | `/api/v1/invitations` | token + `X-Company` | Invite by email                                 |
| GET    | `/api/v1/departments` | token + `X-Company` | Departments                                     |

Send `Authorization: Bearer <token>` and `Accept-Language: ar` or `en`.
Company endpoints take the company's slug in `X-Company`.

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
