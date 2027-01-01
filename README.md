# Taskora

A free, multi-company work platform: projects and tasks, time tracking,
meetings, files and internal chat, in **Arabic (RTL)** and **English (LTR)**.

This repository is the web app and the API for the mobile app.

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

6. (اختياري) املا المشروع ببيانات تجريبية:

    ```bash
    php artisan migrate:fresh --seed
    ```

    ده بيمسح الداتابيز ويعمل شركتين فيهم نفس الناس: **شركة النيل الرقمية** بالعربي (40 موظف) و **Delta Labs** بالإنجليزي (18 موظف). فيهم أقسام وفرق ومشاريع ومهام ومهام فرعية، و sprints خلصت وواحد شغال وواحد جاي، و milestones، وعملاء بساعات قابلة للفوترة، وساعات شغل شهرين و timesheets، وتعليقات و mentions وإشعارات، وفولدرات وملفات وصلاحيات، واجتماعات بأجندة ومهام بعدها، وشات بتفاعلات، وأدوار مخصصة، وسجل تدقيق، ودعوات مستنية. الباسورد لكل الحسابات `password`:

    | الحساب                 | الدور في الشركتين                                                 |
    | ---------------------- | ----------------------------------------------------------------- |
    | `owner@taskora.test`   | Owner، ومشرف عام على المنصة (`/admin` بعد ما تفعّل التحقق بخطوتين) |
    | `admin@taskora.test`   | Admin                                                             |
    | `manager@taskora.test` | Manager                                                           |
    | `member@taskora.test`  | Member                                                            |
    | `guest@taskora.test`   | Guest، شايف المشاريع اللي اتضاف ليها بس                           |

    `SEED_COMPANIES=10` في `.env` بيزوّد شركات تانية بأحجام مختلفة. ولتجربة الضغط: `php artisan db:seed --class=LoadTestSeeder` (300 شركة)، وبعدها `php artisan taskora:perf` يقيس سرعة الصفحات. البيانات دي ما بتتعملش على production.

ملاحظات:

- رابط تأكيد الإيميل بعد التسجيل بيتكتب في `storage/logs/laravel.log` لأن `MAIL_MAILER=log`. افتحه من هناك، أو غيّر إعدادات الإيميل في `.env`.
- الاختبارات: `php artisan test` للـ backend و `npm test` للواجهة. وكل الفحوصات مرة واحدة: `composer ci:check`.
- اختبارات المتصفح (Playwright): `npx playwright install chromium` مرة واحدة، وبعدين `npm run build` و `npm run e2e`. بتمشي المسار الأساسي بالعربي والإنجليزي على داتابيز لوحدها (`database/e2e.sqlite`) ومش بتلمس داتا التطوير.
- تذكيرات الـ Timesheet وتنبيه التايمر اللي شغال أكتر من 12 ساعة وتذكير الاجتماعات قبلها بربع ساعة وتذكير المهام اللي ميعادها قرّب وملخص رسايل الشات والإشعارات بالإيميل وقراءة الـ sprint اليومية للـ burndown بيشتغلوا من الـ scheduler. وانت بتطوّر شغّل `php artisan schedule:work` في Terminal لوحده. على السيرفر اعمل Task في Windows Task Scheduler (أو cron على Linux) يشغّل `php artisan schedule:run` كل دقيقة.

## Project layout

```
app/
├── Domain/                 Business logic, one module per area
│   ├── Shared/             Cross-cutting pieces (Locale enum, UpdateUserLocale action)
│   ├── Companies/          Companies, members, roles, invitations, departments, limits
│   ├── Identity/           Sign in with Google / Microsoft, linked accounts
│   ├── Projects/           Projects, statuses, labels, access (Phase 2)
│   ├── Tasks/              Tasks, subtasks, dependencies      (Phase 2)
│   ├── TimeTracking/       Timers and time entries            (Phase 3)
│   ├── Collaboration/      Comments, files, chat
│   ├── Calendar/           Calendar and events
│   ├── Meetings/           Meetings, Microsoft Teams
│   ├── Reports/            Reports and exports
│   └── Erp/                Quotes, statements of dues, expenses, profit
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
  `ProjectRole` (see Projects and tasks below). Rules about a specific person (an Admin can't
  touch the Owner, a company keeps at least one Owner, no loops in the
  reporting line) live in the Actions.
- **Company roles** (Members → Roles and permissions). A company adds its
  own roles, such as "Accountant": a Member plus chosen permissions
  (reports, time approval, all projects, clients, files, meetings, audit
  log...). Settings, members and roles themselves stay with Owners and
  Admins (`CustomRole::GRANTABLE`). The page shows every role's
  permissions in one table; Owners and Admins give a role from the
  Members page, and deleting one makes its people plain Members again.
  `Membership::permissions()` is the one place permissions are worked out.
- **Admin panel** (Owners and Admins): members by role, waiting
  invitations and join requests, departments, security, company roles,
  usage and the latest audit entries, each linking to its page.
- **Invitations** are emailed, valid for 7 days, and stored as a hash.
  **Invite from an Excel or CSV file** (email, name, department, role;
  English or Arabic headers) shows every row first, with the
  reason a row can't be sent (bad email, twice in the file, already a
  member, unknown department or role, over the member limit); sending
  checks the rows again.
- **Deactivating** a member (Members page) signs them out of every device
  and revokes their API tokens at once; a deactivated member gets a 404
  in the company. Their open tasks go to the person the admin picks (or
  no one); their hours, comments and files stay in reports. The last
  Owner can't be deactivated. **Reactivate** lets them back in, seats
  permitting. The page searches by name, email or job title and filters
  by role, department and status.
- **Verified domain** (Company → Security and sign-in). The company adds a
  DNS TXT record `taskora-verification=<token>` to its email domain and
  clicks Check. Domains anyone can sign up on (gmail.com, outlook.com and
  the rest of `taskora.domains.public`) are refused, and a domain verified
  by one company can't be verified by another. Then people who verify an
  email on that domain (by the email link, or by signing in with Google
  or Microsoft) either **join as Members** by themselves or **ask to
  join**: Owners and Admins get an email and approve or reject on the
  Members page. People who signed up earlier see the company on the
  onboarding page.
- **Required sign-in** (same page). A company can require its Google or
  Microsoft account for everyone (guests from outside the domain are
  spared), and/or two-factor for everyone who signs in with a password.
  Members who signed in another way see a page that explains what to do
  at their next visit; the API answers 403 with `sso_required` or
  `two_factor_required`. The admin turning a rule on must have linked
  that provider, or have two-factor on, so nobody locks themselves out.
  If the provider's keys are removed from Taskora, the rule stops
  applying instead of locking everyone out.
- **Usage limits** are in the `plan_limits` table (one "free" plan: members,
  projects, departments, storage, file size). A company can get higher
  limits through `companies.limit_overrides`. The number of companies one
  person can own is `TASKORA_MAX_COMPANIES_PER_USER` (3).
- **Abuse protection.** Email must be verified before creating or joining a
  company. Rate limits on sign-up, login, invitations, company creation,
  social sign-in and the API (numbers in `config/taskora.php`). Cloudflare
  Turnstile on sign-up once `TURNSTILE_SITE_KEY` and `TURNSTILE_SECRET_KEY`
  are set.
- **Holidays** (Company settings). Owners and Admins add public holidays
  of up to 14 days each. Due-date reminders aren't sent on them (the last
  work day before covers what falls due), reports leave them out of
  capacity, daily meetings skip them, the timesheet reminder moves to the
  work day before, and the calendar shades them with their name.
- **Audit log.** Changes to the company settings (which fields), holidays,
  roles, members, sign-in rules, sharing and deletions are recorded with
  who and when (Company → Audit log).

## Projects and tasks

Pages: `/acme/projects` (the project list, with an Archived tab),
`/acme/projects/VTX` (list) and `/acme/projects/VTX/board`,
`/acme/projects/VTX/settings`, `/acme/my-tasks` and `/acme/teams`. Any of
them takes `?task=VTX-12` to open that task in the side drawer.

- **Projects** have a key (2 to 10 letters, unique in the company) that
  numbers their tasks: `VTX-1`, `VTX-2`... Each new project gets four
  statuses (To do, In progress, Review, Done) that its leads can rename,
  recolor, reorder or replace. A status's category decides whether its tasks
  count as done.
- **Budget.** A project can have one in hours or, with the ERP on, in
  money (the cost of its hours, expenses and products). `projects:check-budgets`
  (hourly) emails its leads and whoever set it at 80% and at 100%, once
  each. Leads see hours; money is only for people who see project profit.
- **Access.** Owners and Admins lead every project. Managers see every
  project. Members and Guests see only the projects they or their teams were
  added to. A project Lead manages it, a Member edits tasks, a Viewer reads.
  Guests are always viewers. Archived projects are read-only.
- **Tasks** have one level of subtasks, assignees, labels, type, priority,
  story points, an estimate, dates and dependencies ("blocked by", no
  loops). Progress is the done share of top-level tasks, weighted by story
  points once any task has them. It updates on every change.
- **Teams** group members. Adding a team to a project adds its people.
  The Teams page shows each member's open and overdue tasks.
- File attachments (T-115) wait for file storage; comments come later.

**Repeating tasks.** A task's drawer sets how often it comes back: every
work day, week, two weeks, month, quarter or year, until a day if wanted.
`tasks:repeat` (hourly) makes the next one on its start day, or its due day
when it has no start, in the company's time zone: a copy of the latest with
its people, labels and subtasks, not done, and its dates moved on
(`App\Domain\Tasks\Actions\RepeatTask`). Changing the latest task changes the
ones after it, and deleting it ends the series. After missed days only the
latest is made, and an archived project's tasks wait.

**Project templates.** A project's settings page saves it as a template,
and the New project window starts from one: its look, statuses, labels,
milestones and tasks with subtasks, none done, dates counted from the new
project's start day (`ManageProjectTemplate`). People, comments and files
aren't kept. Up to 50 templates of 300 tasks.

## Performance page

`app/Domain/Performance`, at `/{company}/performance`: what someone
finished each week or month (tasks and their story points), the share on
time, actual time against the estimates, and tasks opened again after
being done.

- **Compared with themselves only.** Each number has “usual for them”: the
  rate of their earlier periods over as many working days. Holidays and
  approved leave are taken out. There's no single score, no ranking, and
  nothing in payroll reads it.
- **Who sees it.** The person, their manager or the head of their
  department, and the Owner. Admins don't, unless they manage them.
- Tasks in projects the viewer isn't in are counted but not named.
- **Reviews.** Their manager or the Owner writes a review of up to 12
  months next to those months' numbers: what went well, what to improve,
  goals, and an overall rating if they want one, which is their own
  judgement. Only its writer sees the draft. Sharing it emails the person
  (the mail doesn't quote it) and keeps the numbers as they were. The
  person answers once; until then the writer can take it back to a draft.
  A shared review can't be deleted, and nobody reviews themself.

## Jobs and applications

`app/Domain/Hiring`: each company has one public page with its open jobs,
at `/jobs/{company}`, where anyone applies with a CV and no account.

- **Applying.** Name, email, phone, a PDF or Word CV up to 10 MB, a link, and
  the job's own questions. Protected like the request forms (Turnstile, a
  hidden field, rate limits). CVs are private uploads: they count towards
  the company's storage, are scanned when ClamAV is on, and only whoever
  manages hiring opens them.
- **Stages.** New, screening, interview, offer, hired or rejected, with
  notes. “Hire” invites the person by email with the job's title and
  department; they're an employee once they accept. Moving them to another
  stage before that takes the invitation back.
- **Who.** `hiring.manage`: Owners and Admins, or a custom role. The job's
  own person is emailed about each application, and the applicant gets one
  email that it arrived.
- Deleting a job or an application deletes its CVs too.

## Freelancer marketplace

`app/Domain/Market`: companies post projects at `/{company}/market`, and
freelancers with an account but no company answer them at `/freelance`.
Taskora only brings the two together: no money passes through it.

- **Opening it.** In production it's closed until `TASKORA_MARKET=true`,
  and until then only platform admins see it. Have the terms and privacy
  pages reviewed first: they must say Taskora is an intermediary.
- **Public pages.** Open projects and freelancers' published pages are for
  anyone and in the sitemap. Emails and phone numbers never show.
- **Offers.** One for each freelancer and project, seen by its writer and
  the company only. Its page holds everything after it: messages and files,
  the agreement, deliveries, payment and reviews.
- **Agreement.** The company writes the price, deliverables and date; work
  starts when the freelancer agrees to that exact version. They then join
  as a Guest of one project (a new one, or one the company picked), which
  takes no seat, with a task for the work. They see everything in that
  project but its files folder, and leave it when the agreement is done or
  cancelled.
- **Payment.** Both sides say when the money moved. Once both have, and with
  the ERP on, it's added as an expense that waits for approval.
- **Reviews.** Hidden until both are in, or for 14 days.
- **Who.** `market.manage`: Owners and Admins, or a custom role. Platform
  admins handle reports, hide pages and give the verified badge after
  checking a certificate's number; no ID pictures are kept.
- Not in the mobile app or `/api/v1` yet.

## Client pages

One link for each client, without an account, from the Clients page:
how their projects are going (progress and milestones), quotes waiting
for an answer, and their quotes and statements with what they owe.

- `clients.manage` turns a page on, chooses the projects on it, renews its
  link or turns it off. Showing documents and amounts also needs
  `erp.sales`.
- The client never sees people's names, task titles or hours. Documents
  open on their own links, as before. An archived client's page is closed.

## Equipment

What the company owns and gives its people: laptops, cars, phones.

- **Who.** `assets.manage` (Owners and Admins, or a custom role) adds
  equipment, gives it out and takes it back. Everyone but Guests sees what
  they have and confirms they got it.
- **One person at a time.** Each thing keeps everyone who has had it, from
  when to when, and its condition at both ends. Once someone has had it, it
  can't be deleted, only taken out of use.
- **Returning.** A return date is optional. `assets:remind` emails the
  person the day before, once for each date. The list shows what's overdue
  and what's still with someone who left the company.

## Handbook and announcements

Two lists on one page, for everyone but Guests: what the company announces,
and its handbook of policies and how things are done, by section.

- **Writing.** `handbook.manage`: Owners and Admins, or a custom role. A
  page can stay a draft, be for one department only, be pinned (an
  announcement), and be emailed about when it comes out. Pages are plain
  text with `#` headings, `-` and `1.` lists, `**bold**` and links. If its
  department is deleted, only whoever writes sees the page until it's
  given to someone.
- **Who read it.** Opening a page reads it. A page can ask people to press
  "I read it" instead, for a policy they have to know. Whoever writes sees
  who read it, when, and who hasn't, and can email those. A change can ask
  everyone to read it again.
- **In the menu** there's a count of announcements not opened and pages not
  confirmed.

## Requests

People ask the company for things other than leave and money on the
Requests page: a device, a letter, a course. The company sets the kinds,
each with its questions and who approves it.

- **Who approves.** The person's manager (or the head of their
  department), one named person, or the manager and then that person. With
  nobody to decide it, because there's no manager or the named person left
  or is the one asking, it waits for whoever has `requests.manage`: Owners
  and Admins, or a custom role. They also see every request and can decide
  any but their own; an Owner can decide their own.
- **What's kept.** Each request keeps the kind's name, its answers, its
  approvers and who decided what, whatever happens to the kind later. A
  rejection says why.
- **Email.** Whoever it waits for hears about it, and the person hears the
  decision. What they wrote stays in the app.

## Custom task fields

A project can add up to 20 fields of its own to its tasks, from its
settings: text, a number, a date, a choice from a list, or yes/no. They
show in the task, and on the project's list when asked to; the list and
the board can be filtered by the choice ones. Changes are in the task's
history. Repeating tasks and project templates keep the fields and what's
in them. Values are in `tasks.field_values`, by the field's id.

## Public request forms

`app/Domain/Intake`, at `/{company}/forms` for whoever manages clients.
Anyone with a form's link (`/forms/{token}`) fills it in without an
account, on its own page or inside the company's site with an `<iframe>`.

- **What it asks.** The name and a message, the email, phone and company
  name as required, optional or hidden, and up to 15 questions of its own.
- **Where it goes.** Each answer becomes a possible client (with the ERP
  on) or a task in a project, is kept as it was sent, and is emailed to
  whoever looks after the form. The company's Owner takes over once they
  leave.
- **Spam.** `SpamGuard` drops what a robot sends: a hidden field and a form
  sent within 3 seconds. The `public-forms` rate limit is per address and
  per page, and Turnstile is asked when it's set up.
- The public page (`components/public/public-page.tsx`), `SpamGuard` and
  the rate limit are shared by every page for people outside a company.

## Time tracking and approvals

Pages: `/acme/time-tracker` (the timer, your week and its entries;
`?tab=report` for the report), `/acme/approvals` (for managers) and the
dashboard cards on `/acme/dashboard`.

- **Timer.** Start it from a task row, the task drawer or the Time Tracker.
  It runs on the server, so it survives a closed browser, and each person
  has one running timer at most (the database enforces it): starting a new
  one stops the old one. The running timer shows at the top of every page.
  A timer left running for 12 hours sends an email
  (`TASKORA_LONG_TIMER_HOURS`).
- **Timesheet.** A row per task and a column per day. Type `1:30`, `1.5h`
  or `90m` in a cell, or add time by hand with a note and a billable flag.
  The week starts on the day set in Company settings (Saturday, Sunday or
  Monday). Submitting a week locks it.
- **Approval.** A person's manager, or the head of their department, sees
  their submitted weeks under Approvals (Owners and Admins see everyone's).
  Approve, or send the week back with a note that is emailed to its owner.
  Owners and Admins can reopen an approved week; that goes to the audit
  log. On the company's last work day, from 14:00, people who haven't
  submitted get one reminder email.
- **Reports.** Hours by project, member and task (estimate vs actual) for
  any period up to a year, with CSV export (Excel opens it, Arabic
  included). Members see their own time; managers see their reports' time.
- **Dashboard.** Overall tasks, Project track (completed vs created per
  month, 3, 6 or 12 months, per project) and Project progress. The numbers
  are cached for 10 minutes and refresh whenever a task, project or time
  entry changes.

## Files and permissions

Pages: `/acme/files` (the library; `?folder=12&file=34` opens a folder and
a file's details), `/acme/files/admin` (Owners and Admins) and
`/shared/{token}` (links sent to people outside the company).

- **Folders.** Company files, one folder per department, one per project
  and "My files" for each person are created on first use. Inside them,
  anyone with Edit can add folders and upload (drag and drop works).
  Uploading a file with a name that already exists adds a new version;
  any older version can be made current again.
- **Access levels.** View, Comment, Edit, Manage. Defaults come from where
  the folder is: everyone views Company files and Owners and Admins manage
  them; department members edit their department's folder and its head
  manages it; project members get their project role (Lead → Manage,
  Member → Edit, Viewer → View; archived projects are read-only); "My
  files" belongs to its owner. Folders inherit from their parent, and
  shares add access on top.
- **Locked folders.** Locking a folder or file cuts what it inherits: only
  the people it is shared with can open it. The Owner sees locked items
  they can't open and can take access back; that goes to the audit log.
- **Sharing.** Share with a member, a Guest (View or Comment only) or an
  email outside the company, with an optional end date and with or without
  downloads. Outside links need no account and can be turned off for the
  whole company in File administration. People without access can ask for
  it; the request shows under Approvals for whoever manages the item.
- **Trash.** Deleted items stay in the trash for 30 days
  (`TASKORA_FILE_TRASH_DAYS`), then `files:prune` (daily at 03:00) deletes
  them and removes expired shares.
- **Access log.** Every view, download, upload, share and change is logged
  and can't be edited. Owners and Admins filter it by person, folder,
  action and dates, and export it as CSV.
- **Leaving.** When a member leaves, their shares go and their "My files"
  move to their manager (or department head, or an Owner). A Guest removed
  from a project loses what was shared with them inside it.
- **Task attachments.** Files added in the task drawer go to a folder named
  after the task inside the project's folder, so the project's access
  applies.
- **Storage.** Files go to the `local` disk by default. For production set
  `TASKORA_FILES_DISK` to an S3-compatible disk (Cloudflare R2 works);
  downloads use links that expire after 5 minutes. Uploads count towards
  the plan's storage limit.

## Meetings

Pages: `/acme/meetings` (upcoming and past, by project) and
`/acme/meetings/{id}` (one meeting).

- **Scheduling.** A meeting has a title, a start time in the company's
  time zone, a duration, attendees (members and outside emails), an
  agenda and an optional project. Everyone invited gets an email with a
  calendar file (`.ics`) that adds it to Outlook or Google Calendar, and
  Yes / Maybe / No links that work without signing in.
- **Who can invite whom.** Owners and Admins can invite anyone. Managers
  invite the members of their projects and the people in their
  departments or reporting to them. Members schedule meetings inside
  their projects with that project's members. Guests only attend.
- **Where.** In person (a room or address), an online link, or Microsoft
  Teams or Google Meet once the company has connected them (below).
  Owners and Admins pick the default from the gear on the Meetings page.
- **Repeating.** Every work day, every week or every two weeks, up to a
  year ahead (100 meetings at most). Changing or cancelling one asks
  whether it's this meeting only or this and the following ones.
- **During and after.** The organizer keeps the minutes and decisions and
  sends them to everyone when done; action items can be turned into tasks
  in the project. Attendance is ticked by the organizer or confirmed by
  each attendee, and attendees are offered to log the meeting's time on a
  task of its project.
- **Files.** Each meeting gets a locked folder in the file library (inside
  the project's folder when it has one) that only its attendees can open.
- **Summary from text.** With `ANTHROPIC_API_KEY` set, and once an Owner or
  Admin turns it on for the company, whoever runs a meeting pastes its
  transcript (from Google Meet or Teams, or a `.txt`, `.vtt` or `.srt`
  file) or rough notes, and Claude drafts the minutes, decisions and action
  items. The draft is theirs to edit; nothing is added until they say so.
  It runs on the queue. Only the meeting's title, date, agenda, attendees'
  names and text are sent. The text is stored encrypted until the draft is
  written, then erased; Anthropic may keep it for 30 days. Each summary is
  billed to the key's account (about $0.20 for an hour's talk with the
  default model), up to `MEETING_SUMMARIES_PER_MONTH` (100) for each
  company.
- **Reminders.** `meetings:remind` (every 5 minutes) emails attendees 15
  minutes before the start.

### Microsoft Teams (each company's own account)

Each company connects **its own** Microsoft 365 from
`/acme/integrations` (Owners and Admins). Taskora holds no Microsoft
account of its own for this, and one company's settings are never used
for another.

1. In the company's [Microsoft Entra admin center](https://entra.microsoft.com/)
    > **App registrations > New registration**, single tenant.
2. Redirect URI (Web): the one shown on the Integrations page, i.e.
   `APP_URL/integrations/teams/callback`.
3. **API permissions > Microsoft Graph**: delegated `OnlineMeetings.ReadWrite`,
   `OnlineMeetingArtifact.Read.All`, `Calendars.Read`, `User.Read`,
   `offline_access`; then **Grant admin consent**.
4. **Certificates & secrets > New client secret**. Paste the tenant ID,
   client ID, the secret's value and its expiry date in Taskora, then
   **Test connection**.
5. **Connect organizer account**: sign in once with the Microsoft 365
   account that will own the meetings (a shared meetings mailbox works).
   Only that account is accepted.

What it does:

- A meeting scheduled on Teams gets its Teams link before the invitations
  go out; a repeating meeting shares one link. Moving a single meeting
  moves it in Teams; cancelling deletes it if nobody else uses it. If
  Teams refuses, the meeting page says why and offers **Retry** or
  **Link a Teams meeting** (pick one from the organizer's calendar that
  day, or paste a link).
- Attendance is read from Teams' report at 15 minutes, 1 hour, 6 hours
  and 24 hours after the end (`meetings:sync-attendance`, every 5
  minutes, needs the queue worker), or on **Sync now** (once per 5
  minutes). It ticks who attended without touching what people marked
  themselves, and suggests each person's attended minutes when they log
  the meeting's time.
- If the secret stops working or the organizer's sign-in expires, Owners
  and Admins get an email and Teams stops being offered until it's fixed.
  `meetings:check-connections` (daily, 08:00) emails them 30 days before
  the secret's expiry date.
- The secret and the organizer's refresh token are stored encrypted and
  never sent back to the browser or written to logs.

### Google Meet (each company's own account)

Also from `/acme/integrations`, with the company's own Google account:

1. In the [Google Cloud console](https://console.cloud.google.com/), make
   a project for the company (or pick one).
2. **APIs & Services > Library**: turn on the Google Meet REST API, the
   Google Calendar API and the People API.
3. **Google Auth Platform**: **Audience** Internal, and under **Data
   Access** the scopes
   `meetings.space.created`, `meetings.space.readonly`,
   `calendar.events.readonly` and `directory.readonly`.
4. **Google Auth Platform > Clients > Create client**, type Web
   application, with the redirect URI shown on the Integrations page
   (`APP_URL/integrations/google_meet/callback`).
5. Paste the client ID and secret in Taskora, **Test connection**, then
   **Connect organizer account**.

It works like Teams, with these differences:

- A Meet link has no time of its own, so moving a meeting changes nothing
  in Google, and cancelling leaves the unused link as it is.
- Attendance comes from Meet's conference records (one per time the link
  was used), with each signed-in person's email from the company's
  directory. People who joined without signing in show by name only.
- **Link an online meeting** accepts both Teams and Meet links; the link
  says which service it is on. The day's list shows the organizer's
  Google Calendar events that have a Meet link.
- Google client secrets have no expiry date, so there is no reminder.

`MEETINGS_ENABLED=false` turns online meetings off for the whole platform.
`TASKORA_MEETINGS_FAKE=true` swaps Microsoft and Google for a stand-in
that accepts any details (except the secret `wrong-secret`), for trying
the screens locally without a Microsoft or Google account. Never set it
in production.

### GitHub (each company's own account)

**Settings → Integrations → GitHub** links pull requests and commits to
tasks. Each company connects its own GitHub; Taskora holds no GitHub
account or token.

1. An Owner or Admin clicks **Turn on GitHub**. Taskora makes a webhook
   address for the company and a secret, shown once (**Make a new
   secret** replaces it; the old one stops working at once).
2. In GitHub, the company makes a **GitHub App** for its organization
   (Settings → Developer settings → GitHub Apps), or a webhook on one
   organization or repository, with that address and secret. The app
   needs read-only **Contents**, **Pull requests**, **Issues**,
   **Actions** and **Metadata**, and the events listed on the page; a
   webhook needs content type `application/json` and **Send me
   everything**. Then it installs the app on its repositories.
3. A pull request (title, description or branch) or a commit (message or
   branch) that names a task, such as `WEB-12` or `feature/web-12-login`,
   shows in the task drawer, for staff only, and in the task's activity.
4. In a project's settings, **GitHub** picks the status a task moves to
   when its pull request is merged (or none).

5. In a project's settings, an Owner or Admin links the project's
   **repositories** (`acme/website`, or its address). Everything that
   happens in them (pushes, branches, tags, pull requests, reviews,
   issues, comments, releases and workflow runs), with a task number or
   not, shows on the project's **GitHub** tab, and the project's members
   get a notification. Guests get neither, and a workflow that passed only
   shows on the tab. Each person can turn these off, or on by email, in
   Settings → Notifications.

Every delivery is checked against `X-Hub-Signature-256` with the
company's secret, read once (by `X-GitHub-Delivery`), and refused while
GitHub is paused or removed. Only the company's own projects are
matched. Removing GitHub keeps the links already on tasks.

## Sprints, backlog, burndown and velocity

Each project has a **Backlog** tab (`/acme/projects/WEB/backlog`).

- **Planning.** The project's Leads (and Owners and Admins) plan sprints
  with a name, a goal and dates, two weeks by default. Anyone who edits
  the project's tasks moves tasks between the backlog and sprints, by
  dragging them or by ticking them and picking where they go; the task
  drawer has a Sprint field too. Subtasks always go with their task.
- **Running.** One sprint runs at a time. Starting it moves its start to
  today and records what it took on. The **Board** then shows only that
  sprint's tasks, with **All tasks** a click away, and a task added from
  the Board joins the sprint.
- **Completing.** Completing the running sprint moves its unfinished
  tasks to a planned sprint of your choice or back to the backlog, and
  records what it finished. A completed sprint can't be changed; only a
  planned sprint can be deleted (its tasks return to the backlog).
- **Burndown.** `sprints:snapshot` (hourly) records what's left of each
  running sprint for the company's day, so the burndown is drawn from
  those daily readings rather than today's state; only today is read
  live. It counts story points, or tasks when the sprint has none, and
  says how much was added after the start.
- **Velocity.** What the last six completed sprints committed to and
  finished, with the average. The dashboard's Project track card shows
  it too: pick a project, then **Sprint velocity**.

## Reports

**Reports** (`/acme/reports`) is for Owners, Admins and Managers.

- **What it shows.** For a period (the last 30 days by default, a year at
  most): each project's progress, open, overdue and finished tasks and
  hours; each person's hours, billable hours, working hours,
  utilization and tasks; and the same added up per department. Open and
  overdue tasks are counted as they are today; hours and finished tasks
  within the period. Archived projects and Guests are left out.
- **Utilization** is hours logged against working time: the company's
  work days in the period (Company settings) times its working day (work
  hours less the break), counted from the day each person joined.
- **Who sees what.** Owners and Admins see the whole company and can
  narrow it to one department. Managers see their departments: the ones
  they head, with the departments under them, and the one they belong
  to; their people, the people who report to them, and those people's
  projects. Their hours count only those people.
- **Export.** **Download PDF** gives the whole report, **Download CSV** the
  table on screen, both in the language you use the app in; the Arabic
  PDF is right-to-left, set in IBM Plex Sans Arabic (in
  `resources/fonts`, under the SIL Open Font License) by mPDF. An export
  with more than `TASKORA_REPORT_QUEUE_AFTER_ROWS` rows (300) is built by
  the queue worker and emailed as a link, good for two days, that only
  the person who asked can open.

## Clients and billable time

**Clients** (`/acme/clients`) is for Owners, Admins and Managers.

- **Clients.** Each has a name (unique in the company), a contact person,
  an email and notes. Archive a client you no longer work for: its
  projects keep it, but it can't be picked for another. Deleting one
  keeps its projects, with no client.
- **Projects.** In a project's settings, **Client and billing** picks its
  client and whether it is **billable by default**: new time on a
  billable project is marked billable, and anyone logging time can still
  change it on each entry.
- **Hours per client.** The **Clients** tab of Reports adds up each
  client's hours, billable and non-billable, in the period, with each of
  its projects (archived ones too), then work on projects with no client.
  Its CSV has one line per project, ready to invoice.
- **The client's own people** can join a project as Guests. They see the
  project's tasks and the comments meant for them, but not people's
  logged time, nor **internal** comments: tick _Internal_ under a comment
  to keep it among the company's staff. Guests aren't mentioned in an
  internal comment, and the activity it makes is hidden from them too.

## ERP: quotes, statements of dues, expenses, people and payroll

A company's Owner or Admin turns it on from **ERP** in the company menu.
A switch at the top of the sidebar then moves between the company's work
and the ERP, which has its own dashboard and menu. Turning it off hides
it and keeps its data. The code is in `app/Domain/Erp`.

- **No tax invoices yet.** The paper that adds up what a client owes is a
  **statement of dues** (كشف مستحقات), and every one says it isn't a tax
  invoice. Nothing is sent to ZATCA or the Egyptian authority. What they
  need later is kept now: registered details as they were on the day of
  issue, and tax worked out once per rate, after the discount.
- **Who sees what.** `erp.sales` is quotes, statements, payments, clients,
  catalogue and rates; `erp.expenses` approves the company's expenses;
  `erp.finance` sees what hours cost and the profit, and closes periods.
  `erp.people` runs everyone's leave, attendance and advances.
  `erp.payroll` runs contracts and payroll, and is the only one that shows
  salaries. `erp.stock` runs suppliers, purchases and stock. Owners have
  all six. Admins have all but `erp.finance` and
  `erp.payroll`. An **Accountant** role (the first three) and an **HR**
  role (`erp.people`) are added the first time the ERP is turned on; an
  Owner adds `erp.payroll` to a role by hand. Everyone but Guests has **My
  page**: their own leave, attendance, advances, salary and expenses.
- **Potential clients** are a board of who may become a client: new,
  contacted, interested, quote, won, not going ahead. Each has someone who
  follows them up, a next step and its day (`erp:remind-leads` emails that
  person in the morning, once per day set), and what was said each time. A
  quote made from one, or winning it, makes the client or takes the one of
  the same name; a client accepting the quote wins it. Closing one as not
  going ahead asks why. Won and lost ones leave the board after 30 days,
  and a search still finds them. `erp.sales` runs them.
- **Quotes** are written in Arabic or English, issued, and sent as a link
  the client opens without an account to read, download, accept or
  decline. An accepted one becomes a statement in one click.
- **A statement can repeat** every month, quarter or year, for a client on
  a fixed amount. On its day `erp:repeat-statements` (hourly) writes a
  **draft** copied from the latest one issued, so a new price carries on,
  with the period it covers, and emails whoever set it up to check it.
  Nothing is issued or sent on its own. An archived client gets none, and a
  statement with hours or expenses can't repeat, because those are billed
  once.
- **Statements** come from billable hours in **approved** weeks and
  approved expenses, or are written by hand from the catalogue. An hour
  is never on two statements. The rate is the project's, else the
  client's, else the person's, else the general one. Payments are only
  recorded: no money moves.
- **Client accounts** run what a client was billed and paid over a
  period, with a PDF to send, and split what they owe by how late it is.
  A reminder goes by hand, or on its own once ERP settings turn it on: 3,
  14 and 30 days after the due date, at most one email a week
  (`erp:remind-clients`, daily).
- **The journal** gives the accountant the period as double entries, with
  a CSV and their own account numbers. It's worked out from the records,
  not stored, so close the period before handing it over. It isn't a full
  set of books. Salaries and advances are in it only for someone with
  `erp.payroll`.
- **Issued is final.** An issued document has a number with no gaps and
  can't be edited or deleted, only cancelled with a reason. Projects,
  tasks, clients and weeks with billed hours can't be deleted or
  reopened, and a company with issued documents must be exported within
  the 7 days before it is deleted.
- **Expenses** take a photo or PDF of the receipt and wait for the
  person's manager or whoever has `erp.expenses`.
- **Leave** is asked for as full days, a morning or an afternoon, and
  decided by the person's manager, their department's head or whoever has
  `erp.people`; nobody but an Owner decides on their own. Public holidays
  never count, weekly days off only for a type that says so. A company
  starts with annual (21 days), sick and unpaid leave, and in Egypt casual
  leave (7 days, off the annual balance). These days are a starting point
  to check against contracts and the law. A person's year can differ, with
  days carried over. Approved leave shows by name on the calendar, without
  its type, and comes off the time people had in Reports.
- **Attendance** is a button for coming in and leaving, on the server's
  clock, more than once a day. Late counts from the company's working
  hours after a grace period; a past work day with no attendance, leave or
  holiday is an absence. Only a manager or `erp.people` corrects times,
  and the correction shows. It counts from the day it's turned on.
- **Being at work.** A company can ask for more than a press
  (`AttendanceCheck`, Attendance settings): a location within one of its
  places, a registered device, either, or both. The position is compared
  and not kept, only which place it matched. Whoever has `erp.people`
  registers a device for everyone by opening the settings on it; anyone
  else asks for the one they're on, for themselves. A device keeps a secret
  token (a cookie, or the `X-Attendance-Device` header from the app) and
  the database its hash. Clocking out always works, and shows when it was
  from elsewhere. Browsers only give a location over **https**. A
  determined person can fake a browser's location, so `both` is the
  strictest.
- **Working from home** is asked for like leave: a day, a period or until
  further notice, on some days of the week or all. Once their manager or
  `erp.people` approves, the person clocks in from anywhere on those days,
  and the day shows as worked from home.
- **Advances** go from a request to approval (maybe for less), paying out
  and monthly repayments. Only the person and `erp.people` see them, not
  their manager. As with payments, no money moves.
- **Purchasing and stock** are for companies that sell products, and off
  until ERP settings turn them on. A purchase is ordered, received in one
  go or more, sent back or closed short, and paid. Stock is one warehouse
  at average cost, with shipping shared by value. Issuing a statement
  takes its tracked products out and refuses more than there is;
  cancelling puts them back. A mistake is put right with a count, never by
  editing. What products sold, used or lost had cost comes off the profit.
- **Contracts** are what someone is paid from a day until another: basic,
  housing, transport and other, with their insurance. A raise or a renewal
  is a new contract, which ends the one before it. Whoever has
  `erp.payroll` hears about contracts and IDs 60 days before they run out,
  and trial periods 14 (`erp:remind-contracts`, daily). ID numbers and
  IBANs are encrypted, and the signed copy opens only for its person and
  `erp.payroll`.
- **Payroll** is one draft a month, worked out from contracts, absence,
  unpaid leave, advances and rates, with additions and deductions by hand.
  Approving works it out once more, records the advances' repayments and
  shows each person their payslip; it can be reopened until it's marked as
  paid. A 30-day basis is the default, late days only show, and nobody but
  an Owner changes their own. Amounts never go in the audit log or an
  email. The bank list is a CSV to copy from, and no money moves.
- **Overtime, sick pay, leaving and the wages file.** Attendance suggests
  overtime but none is paid until its hours are written on the payslip. A
  leave type can pay less as it goes on, as Saudi sick leave does. A
  contract with an end date can have a settlement: the end-of-service
  award, unused leave and advances still owed. Saudi companies get a wage
  protection file for approved months; try the first one with the bank.
- **Insurance and tax rates** are dated settings, for Saudi Arabia or
  Egypt (`PayrollDefaults` says where each came from). They are a starting
  point: the pages say so until someone records an accountant's review,
  and changing a rate takes the review away.
- **Profit** is what statements bill before tax, less the cost of hours
  and approved expenses, per project and client, with a CSV. A company
  can let project leads see their own project's total.
- **API.** The same under `/api/v1/erp`, see `/docs/api`.

## Getting started

A new company's dashboard opens with its first steps: a project, tasks,
people, clients, the logo and the ERP, each with a button to its place.
Owners and Admins see it. A step ticks itself when the company has the
thing (`App\Domain\Companies\Queries\GettingStarted`), and the card goes away
once all are done or someone hides it (`companies.settings`).

## Search

The search box at the top of the sidebar (Ctrl+K) finds tasks by title or
number (`WEB-12`), projects, clients, potential clients, people, meetings,
files, quotes and statements, besides the app's pages. Every word typed has to be there, in
any order; up to five of each kind show, open ones before finished ones.

`App\Domain\Search\Queries\GlobalSearch` asks each part of the app by that
part's own rules, so nobody finds what they can't open: projects they
aren't in, others' meetings, locked files, clients without the permission.
A new kind of result is a method there, a kind in
`resources/js/lib/search.ts` and its address.

## Importing from Excel

**Import from Excel** on the clients page, the ERP's services and products,
and a project's page adds many at once from an `.xlsx` or CSV file (up to
500 rows and 2 MB). `app/Domain/Import` has one class per kind of thing,
all on `SheetImport`.

- **Template.** Each has one to download, in the person's language, with
  two example rows. A person's own file works too: any line of the first
  ten can name the columns, in Arabic or English and by common names
  ("Customer", "المسؤول"); the words are in `lang/*/imports.php`. Columns
  that mean nothing are named and left out.
- **Every row is shown first** with the reason it can't be added; adding
  checks the rows again and adds the good ones together. A client, item or
  task whose name is already there is left out, so importing a file twice
  doesn't double anything.
- **Clients** bring their registered details when the ERP is on and the
  person may change them. **Items** can start their stock: a quantity and
  what one cost. **Tasks** name people by email or full name; statuses and
  labels must be the project's already. Each person gets one notification
  for all the tasks they were given, and the Teams channel gets none.
- Dates are day/month/year or year-month-day, and Arabic digits work.
- Files are read by `SheetReader`, a small reader with limits on every
  part (no spreadsheet package; `.xls` isn't read). Importing is on the
  web only; the API adds things one by one.

## Calendar, timeline and milestones

Pages: `/acme/calendar` (month and week), the **Timeline** tab of each
project (`/acme/projects/WEB/timeline`, day and week), and a day timeline
of the person's own work on the dashboard.

- **What shows.** Meetings, task dates (a task runs from its start date
  to its due date) and milestones, each in its project's colour. Without
  a project filter the calendar shows the person's own meetings and the
  tasks of every project they can see; **Only mine** narrows tasks to
  theirs. A project's timeline shows all its meetings to Owners and
  Admins, and the ones they're invited to for everyone else.
- **Adding.** **Add schedule**, or a click on an empty day, offers a
  meeting (with that date), a milestone or a task due that day.
- **Moving.** Drag a task, a meeting or a milestone to another day, or a
  meeting along the day's hours (15 minutes at a time). Only people who
  can edit the item can move it; a repeating meeting moves this time
  only. In Arabic, time runs right to left.
- **Milestones.** Each project has dated milestones, added from the
  Timeline tab by anyone who edits the project's tasks. A task is linked
  to one from its drawer (a subtask follows its parent), and the
  milestone shows how many of its tasks are done.
- **Working hours.** Company settings hold the working day and an
  optional break; the day timeline covers those hours and shades the
  break.
- **Times.** Meetings are stored in UTC and shown in the company's time
  zone; dates are plain days.

## Chat

Page: `/acme/chat`. The sidebar's Chat item shows how many messages are
unread.

- **Direct messages and groups.** One chat per pair of people, and group
  chats of up to 8. Bigger teams use rooms.
- **Rooms.** Public rooms anyone (but guests) can find under Browse rooms
  and join; private rooms are invite only. Owners and Admins choose
  whether everyone or only Managers and above create rooms. Each project
  and department gets its own room that follows its members: someone
  taken off a project loses its room at once.
- **Messages.** Threads, @mentions (and @room), the eight reactions,
  editing and deleting your own messages, pinning, and files. Files go to
  a locked "Chat files" folder in the library that only the chat can
  open. Writing a task key like `VTX-124` shows the task as a card to
  people who can see it, and any message can be turned into a task.
- **Sent, delivered, seen.** Your own messages carry a mark by the time:
  one tick when sent, two when everyone got it (Taskora is open, on any
  page or in the app), and two bright ones when everyone opened the chat.
  In groups and rooms the message's menu tells who saw it. A chat open in
  a background tab counts as delivered, not seen; people who joined after
  the message don't count, and replies in threads carry no marks.
- **Notifications.** Direct messages, group messages and mentions show up
  in the app; mentions arrive even in muted chats. What's still unread
  after 10 minutes is emailed as one digest (`chat:digest`, every 5
  minutes).
- **Admin.** Owners and Admins moderate public rooms (removing people or
  messages and archiving rooms are recorded in the audit log), set how
  long messages are kept (`chat:prune` deletes older ones nightly) and
  whether guests can chat. Guests only ever chat with people on their
  own projects.
- **Live updates.** With [Laravel Reverb](https://laravel.com/docs/reverb)
  running (`BROADCAST_CONNECTION=reverb`, the `REVERB_*` settings and
  `php artisan reverb:start`), new messages, typing and who's online show
  up live. Without it the chat page refreshes every 20 seconds. Only ids
  travel over the socket; the content always comes through the normal,
  access-checked pages.

## Collaboration

- **Comments.** Tasks (in the task drawer) and projects (the Activity
  tab) have comments. Anyone who can see the project can comment, viewers
  included; people who edit tasks can attach files, which are kept with
  the task's or project's files. Typing `@` mentions someone on the
  project. Authors edit and delete their own comments (an edited one says
  so), project leads remove any, and an archived project's comments are
  closed.
- **Activity log.** Every change to a task (created, status, fields,
  assignees, labels, blockers, comments, deleted) and to a project (name,
  dates, archive, members) is recorded and shown as a sentence in the
  reader's language: in the drawer for one task, and on the project's
  Activity tab for all of them, 50 at a time.
- **Notifications.** The bell at the top counts what's unread in the
  current company: being assigned, being mentioned, a task of yours due
  soon (`tasks:remind-due`, hourly; `TASKORA_DUE_SOON_DAYS`, default 1)
  and meeting invitations. Settings > Notifications turns each kind on or
  off, in the app and by email. Emails are one digest of what's still
  unread after `TASKORA_NOTIFICATION_DIGEST_MINUTES` (default 10), sent
  through the queue by `notifications:digest` every 5 minutes. The
  phone app gets the same as push notifications, in the reader's
  language, once `TASKORA_PUSH` is on (see
  [mobile/README.md](mobile/README.md)).
- **Project tabs.** List, Board, Files (the project's files and its
  tasks' attachments together), Members and Activity, each at its own
  address (`/projects/WEB/files` and so on).
- **Live updates.** With Reverb running, the Board, the list, comments,
  the activity log and the bell update without a reload. A project's
  channel only lets in people who can see the project.
- **Teams channel** (Project settings, for its leads, Owners and
  Admins). Paste the address of a Microsoft Teams Workflows webhook (in
  Teams: the channel's ⋯ → Workflows → "Post to a channel when a webhook
  request is received") and pick what to post: a task added, a task done,
  a task due soon (with the due reminders). Each message is an Adaptive
  Card in the company's language with a link to the task; subtasks stay
  quiet. Only HTTPS addresses on `logic.azure.com` or
  `api.powerplatform.com` are accepted (`taskora.channels.hosts`), the
  address is stored encrypted and never sent to the browser, and **Send a
  test message** tries it. After three failed messages in a row the
  channel turns itself off, the company's Owners and Admins get an email,
  and saving the settings turns it back on. Connecting, disconnecting and
  turning off are in the audit log.

## Security

- **Mobile sign-in.** `POST /api/v1/auth/token` needs a verified email
  and, with two-factor sign-in on, a code from the authenticator app or a
  recovery code. Tries are limited per email and per address. Google,
  Microsoft and passkeys go through the web's own sign-in page
  (`/app/sign-in`), which gives the app a one-time code (PKCE).
- **Tokens.** API tokens expire after 60 days (`SANCTUM_TOKEN_EXPIRATION`,
  in minutes); expired ones are cleared daily. Settings > Devices lists
  them and signs any of them out.
- **Headers.** Every answer has `X-Content-Type-Options`,
  `Referrer-Policy`, `X-Frame-Options` and `Permissions-Policy`, and HSTS
  over HTTPS. Pages get a Content Security Policy with a nonce
  (`TASKORA_CSP=false` turns it off; it is off while `npm run dev` runs).
- **Going live.** Copy `.env.production.example`, then run
  `php artisan taskora:prod-check`: it fails on debug mode, http links,
  insecure cookies, debug logs, mail that isn't sent and tokens that never
  expire. Set `TRUSTED_PROXIES` behind Cloudflare.
- **Speed.** `php artisan taskora:perf` times 23 main pages as an Owner
  and as a Member, with their query counts (`tests/Feature/Performance`
  holds each page under 60 queries and no query run 10 times). On the demo
  data the slowest, the dashboard of a 40-person company, answers in about
  0.35 s. With 50 projects and 5,000 tasks the dashboard answers in under
  0.1 s: its project list (up to 2,000 tasks) follows as a deferred prop
  in about 0.8 s, the same time the Projects page takes. Measure with
  `INERTIA_DEVTOOLS_ENABLED=false`: the Inertia devtools, on by default in
  local, triple the time of the big pages.
- **Tests.** `tests/Feature/Security` checks every company route (web and
  API) against people from other companies, the roles' permissions, the
  headers and the sign-in rules. A new route parameter fails the
  isolation test until it is added there.
- **Running it.** [docs/deploy.md](docs/deploy.md) covers the queue
  worker (Supervisor), the scheduler (cron), `/up` for an uptime monitor,
  Sentry for errors, ClamAV, and the daily encrypted backup with
  `php artisan taskora:restore`. The `backup` workflow restores a backup
  on MySQL every week to prove it works.

## Platform admin

`/admin` is for the people who run Taskora, not for companies (T-605).
Give someone access from the server; there is no way to do it in the app:

```bash
php artisan taskora:super-admin you@your-domain.com           # grant
php artisan taskora:super-admin you@your-domain.com --revoke  # take away
```

They also need two-factor sign-in on, and they confirm their password on
the way in. Everyone else gets a 404 there.

- **Overview.** People, sign-ups this week, people active in the last 7
  and 30 days (`users.last_active_at`, written at most once an hour),
  companies, and what's suspended.
- **Companies.** Search by name, address or domain. A company's page shows
  its owners and use, sets its own limits over its plan's (T-604; an empty
  box keeps the plan's number), and suspends it: nobody can open it, and
  nothing in it is deleted.
- **People.** Search by name or email, and suspend an account: it's signed
  out everywhere, its app tokens are revoked, and it can't sign in until
  restored. Platform admins can't be suspended.
- **Log.** Every change made there, and every grant from the command line,
  with who made it (`platform_audit_logs`).

## Deleting and exporting

- **Deleting a company.** An Owner types its name (and their password).
  It closes for everyone at once, and every Owner gets an email with the
  date it goes. For 14 days any Owner can bring it back from
  `/companies/deleted` (onboarding links there too). Then the scheduler's
  `taskora:purge-deleted` (hourly) erases it: rows, files on every disk,
  exports and logo.
- **Deleting an account.** It signs the person out everywhere, revokes the
  app's tokens, closes the companies where they're the only person, and
  stops all email to them. Signing in within 14 days shows a page to keep
  it, which brings those companies back. After that the account is erased
  as before: they leave every company and what they did there stays under
  "Deleted user". While they alone own a company others work in, deleting
  is refused until they hand it over.
- **Personal export.** Settings > Profile > Download your data emails a
  link (48 hours, signed in only) to a ZIP with their profile, sign-in
  methods, companies and roles, time entries, timesheets, tasks, comments,
  meetings, chat messages, uploads and account history, each as JSON and
  CSV.
- `TASKORA_DELETION_GRACE_DAYS` changes the 14 days.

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

## Mobile app

`mobile/` is the Android and iPhone app (Flutter). How to
try it on a phone, build it, and turn on push notifications:
[mobile/README.md](mobile/README.md).

## Landing page, terms and privacy

`/` is the public landing page (`pages/welcome.tsx`): what Taskora does, three
screenshots of the app and the sign-up buttons. Its screenshots live in
`public/images/landing/{ar,en}/` and the link preview in
`public/images/landing/og.png`.

Every public page has a title and description for search engines, a canonical
address and `hreflang` links for Arabic and English (`?lang=ar` / `?lang=en`),
and `/sitemap.xml` lists them (`app/Http/Controllers/Site/PublicPageController.php`).

`/terms` and `/privacy` are written in Markdown in `resources/legal/{ar,en}/`.
They are drafts: have a lawyer review them before launch, and add who runs the
service and which law applies. Set the contact address in `.env`:

```
TASKORA_LEGAL_CONTACT=legal@your-domain.com
```

Sign-up asks people to accept both, and the account keeps when and which version
they accepted (`users.terms_accepted_at`, `users.terms_version`). Signing up with
Google or Microsoft counts as accepting, and the button says so. When the texts
change, raise `taskora.legal.version` in `config/taskora.php`.

Google's consent screen asks for the privacy policy's address: use
`https://your-domain.com/privacy`.

## Languages and direction

The server picks the language for each request (`app/Http/Middleware/SetLocale.php`):
a `?lang=` in the address (the public pages use it), the user's saved choice, then the `locale` cookie, then the browser's
`Accept-Language`, then `APP_LOCALE` (Arabic by default). It renders
`<html lang dir>` and shares `locale` and `direction` with the page.

The language button (`components/language-switcher.tsx`) flips the page in
place, with no reload, and saves the choice (`POST /locale`).

Three checks keep both languages whole:

- `tests/Feature/Localization/TranslationsTest.php` fails when a line in
  `lang/` is missing from the other language.
- `resources/js/i18n/i18n.test.tsx` fails when the two JSON files differ,
  or when the code asks for a key (`t('…')`) that neither has.
- `e2e/screens.spec.ts` opens every main screen in Arabic and in English,
  at desktop and phone widths, and fails on a wrong `dir`, a page wider
  than the window, or an error in the browser. `npm run check:rtl` keeps
  physical `left`/`right` classes out of the code.

## API v1

**Mobile sign-in with Google or Microsoft.** The app signs in with the
provider's own SDK and sends the ID token. Taskora checks it against the
provider's published keys (kept for an hour), its expiry, its issuer and
its audience: the web client ID or one of `GOOGLE_MOBILE_CLIENT_IDS` /
`MICROSOFT_MOBILE_CLIENT_IDS`. The account is then found or made exactly
as on the web, two-factor sign-in still applies, and the token remembers
the provider, so a company that requires Google or Microsoft sign-in
accepts it.

**Reference:** `/docs/api` lists every endpoint with its fields, answers
and a "Send API Request" panel (the raw OpenAPI file is at
`/docs/api.json`). It is built from the code by
[Scramble](https://scramble.dedoc.co), so it stays in step with the
routes; `php artisan optimize` builds it ahead (`scramble:cache`), and a
test fails if an endpoint is missing from it. It is open to everyone;
`TASKORA_API_DOCS=false` keeps it to local machines.

| Method        | Path                                                             | Auth                | Purpose                                                                                                 |
| ------------- | ---------------------------------------------------------------- | ------------------- | ------------------------------------------------------------------------------------------------------- |
| GET           | `/api/v1/ping`                                                   | none                | Health check                                                                                            |
| POST          | `/api/v1/auth/token`                                             | none                | Email + password + `device_name` (+ `code` or `recovery_code` with 2FA) → token that expires in 60 days |
| POST          | `/api/v1/auth/google`, `/api/v1/auth/microsoft`                  | none                | `id_token` from the app's own Google or Microsoft sign-in + `device_name` (+ 2FA code) → token          |
| POST          | `/api/v1/auth/browser`                                           | none                | `code` from the page `/app/sign-in`, its `verifier` and `device_name` → token                           |
| DELETE        | `/api/v1/auth/token`                                             | token               | Revoke the current token                                                                                |
| GET           | `/api/v1/me/devices`                                             | token               | Signed-in devices                                                                                       |
| DELETE        | `/api/v1/me/devices/{id}`                                        | token               | Sign a device out                                                                                       |
| GET           | `/api/v1/app`                                                    | none                | What the server offers: sign-in ways, live updates, links                                               |
| DELETE        | `/api/v1/me`                                                     | token               | Close the account (`password`, or `email` for one with no password)                                     |
| PUT, DELETE   | `/api/v1/me/push-device`                                         | token               | The phone's push `token` (its Firebase installation id) and `platform`                                  |
| GET, POST     | `/api/v1/tasks/{id}/comments`, `/api/v1/projects/{key}/comments` | token + `X-Company` | Read and write comments (`body`, `mention_ids[]`, `files[]`)                                            |
| PATCH, DELETE | `/api/v1/comments/{id}`                                          | token + `X-Company` | Change or remove a comment                                                                              |
| GET           | `/api/v1/notifications`                                          | token + `X-Company` | The bell: 30 at a time (`before`), and how many are unread                                              |
| POST          | `/api/v1/notifications/read`, `/api/v1/notifications/{id}/read`  | token + `X-Company` | Mark all, or one, as read                                                                               |
| GET           | `/api/v1/me`                                                     | token               | The signed-in user                                                                                      |
| PATCH         | `/api/v1/me/locale`                                              | token               | Save the interface language                                                                             |
| GET           | `/api/v1/companies`                                              | token               | The user's companies, with role and permissions                                                         |
| POST          | `/api/v1/companies`                                              | token               | Register a company (verified email)                                                                     |
| GET           | `/api/v1/company`                                                | token + `X-Company` | The current company                                                                                     |
| GET           | `/api/v1/members`                                                | token + `X-Company` | Members (cursor pagination)                                                                             |
| POST          | `/api/v1/invitations`                                            | token + `X-Company` | Invite by email                                                                                         |
| GET           | `/api/v1/departments`                                            | token + `X-Company` | Departments                                                                                             |

Projects and tasks (all need a token and `X-Company`):

| Method                | Path                                                             | What it does                                                            |
| --------------------- | ---------------------------------------------------------------- | ----------------------------------------------------------------------- |
| GET/POST              | `/api/v1/projects`                                               | Projects you can see / create one                                       |
| GET/PATCH/DELETE      | `/api/v1/projects/{key}`                                         | One project                                                             |
| POST/DELETE           | `/api/v1/projects/{key}/archive`                                 | Archive / restore                                                       |
| PUT/DELETE            | `/api/v1/projects/{key}/members/{user}`                          | Add or change a member / remove one                                     |
| GET                   | `/api/v1/performance`, `.../{user}`                              | Whose performance you see, and someone's (`by`, `at`)                   |
| GET/POST              | `/api/v1/performance/{user}/reviews`                             | Someone's reviews, or start one (`from`, `to` as `2027-01`)             |
| GET/PUT/DELETE        | `/api/v1/reviews/{id}`                                           | One review; change or delete its draft                                  |
| POST                  | `/api/v1/reviews/{id}/share`, `.../take-back`, `.../acknowledge` | Share it, take it back, or answer it (`reply`)                          |
| GET/POST/PUT/DELETE   | `/api/v1/assets`, `.../{id}`                                     | Equipment you have (`view=all`, `state`, `q` need `assets.manage`)      |
| POST                  | `/api/v1/assets/{id}/give`, `.../take-back`, `.../confirm`       | Give it out, take it back, or say you got it                            |
| PUT                   | `/api/v1/assets/{id}/due`, `.../retired`                         | Change its return date, or take it out of use                           |
| GET/POST/PUT/DELETE   | `/api/v1/handbook`, `.../{id}`                                   | Announcements and the handbook (`kind`, `q`); opening one reads it      |
| POST                  | `/api/v1/handbook/{id}/confirm`, `.../remind`                    | Say you read it, or email those who haven't                             |
| GET                   | `/api/v1/handbook/{id}/readers`                                  | Who read it (`handbook.manage`)                                         |
| GET/POST/PUT/DELETE   | `/api/v1/request-types`, `.../{id}`                              | What people can ask for (changing needs `requests.manage`)              |
| POST                  | `/api/v1/request-types/{id}/requests`                            | Ask for it (`answers`, `note`)                                          |
| GET                   | `/api/v1/requests`, `.../{id}`                                   | Requests (`view`: mine, review, all; `status`), and one                 |
| POST                  | `/api/v1/requests/{id}/approve`, `.../reject`, `.../cancel`      | Decide, with a `note`, or cancel yours                                  |
| GET/POST/PUT/DELETE   | `/api/v1/jobs`, `.../{job}`                                      | Jobs the company is hiring for (`hiring.manage`)                        |
| GET                   | `/api/v1/jobs/{job}/applications`                                | Who applied (`stage`)                                                   |
| GET/DELETE            | `/api/v1/jobs/{job}/applications/{id}`, `.../cv`                 | One application, and its CV                                             |
| POST                  | `/api/v1/jobs/{job}/applications/{id}/stage`, `/hire`, `/notes`  | Move it, hire them, add a note                                          |
| GET/PUT/DELETE        | `/api/v1/clients/{client}/page`, POST `.../renew`                | A client's own page, and a new link for it (`clients.manage`)           |
| GET/POST/PUT/DELETE   | `/api/v1/projects/{key}/task-fields`, `.../{id}`                 | A project's own task fields; a task's `fields` holds their values by id |
| GET/POST/PUT/DELETE   | `/api/v1/forms`, `.../{id}/entries`                              | Public request forms and what came in                                   |
| GET/PUT/DELETE        | `/api/v1/projects/{key}/budget`                                  | Its budget (`kind`, `total`) and what's spent                           |
| GET/POST/PATCH/DELETE | `/api/v1/projects/{key}/statuses`, `.../labels`                  | Statuses and labels                                                     |
| GET/POST              | `/api/v1/projects/{key}/tasks`                                   | Tasks (filters: status, assignee, label, q)                             |
| GET/PATCH/DELETE      | `/api/v1/tasks/{id or VTX-12}`                                   | One task                                                                |
| POST                  | `/api/v1/tasks/{task}/move`, `.../complete`                      | Move on the board / mark done                                           |
| POST/DELETE           | `/api/v1/tasks/{task}/dependencies`                              | Add or remove a blocker                                                 |
| GET                   | `/api/v1/my-tasks`                                               | Your tasks: overdue, today, upcoming, done                              |
| GET/POST/PATCH/DELETE | `/api/v1/teams`                                                  | Teams                                                                   |

Time tracking (all need a token and `X-Company`):

| Method          | Path                                            | What it does                                   |
| --------------- | ----------------------------------------------- | ---------------------------------------------- |
| GET/POST/DELETE | `/api/v1/timer`                                 | Your running timer / start one / stop it       |
| GET/POST        | `/api/v1/time-entries`                          | Your entries (cursor pagination) / add time    |
| PATCH/DELETE    | `/api/v1/time-entries/{id}`                     | Change or delete an entry                      |
| GET             | `/api/v1/timesheet?week=2026-12-17`             | The weekly grid with totals and status         |
| PUT             | `/api/v1/timesheet/cells`                       | Set one task's minutes on one day              |
| POST            | `/api/v1/timesheet/submit`                      | Submit a week for approval                     |
| GET             | `/api/v1/time-reports`                          | Hours by project, member and task              |
| GET             | `/api/v1/approvals`                             | Weeks waiting for you, and recently reviewed   |
| POST            | `/api/v1/timesheets/{id}/approve`, `.../reject` | Approve / send back with a `note`              |
| POST            | `/api/v1/timesheets/{id}/reopen`                | Reopen a reviewed week (Owners and Admins)     |
| PUT/DELETE      | `/api/v1/tasks/{ref}/repeat`                    | Make a task come back (`frequency`, `ends_on`) |
| GET             | `/api/v1/project-templates`                     | Templates: `template_id` when making a project |
| POST            | `/api/v1/projects/{key}/template`               | Save a project as a template (`name`)          |
| DELETE          | `/api/v1/project-templates/{id}`                | Delete a template                              |
| GET             | `/api/v1/dashboard`                             | The dashboard numbers (`project_id`, `months`) |
| GET             | `/api/v1/search?q=`                             | Up to five of each kind the person can open    |

Files (all need a token and `X-Company`; `{type}` is `folder` or `file`):

| Method           | Path                                                            | What it does                                             |
| ---------------- | --------------------------------------------------------------- | -------------------------------------------------------- |
| GET              | `/api/v1/files/tree`                                            | Your top folders and what is shared with you             |
| GET/POST         | `/api/v1/files`                                                 | Search (`q`, `type`) / upload (`folder_id` or `task_id`) |
| GET/PATCH/DELETE | `/api/v1/files/{id}`                                            | One file with versions / rename or move / trash          |
| GET              | `/api/v1/files/{id}/download`                                   | A download link that expires in 5 minutes                |
| POST             | `/api/v1/files/{id}/versions/{version}/restore`                 | Make an older version current                            |
| GET/PATCH/DELETE | `/api/v1/folders/{id}`, POST `/api/v1/folders`                  | Folder contents / rename or move / trash / create        |
| GET              | `/api/v1/files/trash`                                           | Your trash                                               |
| POST/DELETE      | `/api/v1/trash/{type}/{id}/restore`, `.../{id}`                 | Restore / delete forever                                 |
| POST/DELETE      | `/api/v1/items/{type}/{id}/shares`, `/shares/{id}`              | Share / remove a share                                   |
| POST             | `/api/v1/items/{type}/{id}/restrict`, `.../reclaim`             | Lock or unlock / take back access (Owner)                |
| GET/POST         | `/api/v1/access-requests`, `/items/{type}/{id}/access-requests` | Requests waiting for you / ask for access                |
| POST             | `/api/v1/access-requests/{id}/approve`, `.../reject`            | Decide a request                                         |
| GET              | `/api/v1/files/activity`                                        | The access log (Owners and Admins)                       |
| GET              | `/api/v1/tasks/{task}/attachments`                              | A task's attachments                                     |

Meetings (token and `X-Company`):

| Method            | Path                                                            | What it does                                                     |
| ----------------- | --------------------------------------------------------------- | ---------------------------------------------------------------- |
| GET/POST          | `/api/v1/meetings`                                              | Your meetings (`view=past`, `project`) / schedule one            |
| GET/PATCH         | `/api/v1/meetings/{id}`                                         | One meeting / change it (`scope`: `one` or `following`)          |
| POST              | `/api/v1/meetings/{id}/cancel`                                  | Cancel (`following: true` for the rest of the series)            |
| POST              | `/api/v1/meetings/{id}/respond`                                 | Answer: `accepted`, `tentative` or `declined`                    |
| PUT               | `/api/v1/meetings/{id}/agenda`, `.../minutes`                   | Save the agenda / the minutes and decisions (`close` sends them) |
| POST/PUT/DELETE   | `/api/v1/meetings/{id}/summary`                                 | Draft the minutes from `text` / add what you kept / discard it   |
| PUT/POST          | `/api/v1/meetings/{id}/attendance`, `.../attendance/confirm`    | Mark who attended / confirm you attended                         |
| POST/PATCH/DELETE | `/api/v1/meetings/{id}/action-items`, `.../action-items/{item}` | Action items                                                     |
| POST              | `/api/v1/meetings/{id}/action-items/{item}/task`                | Turn an action item into a task                                  |
| POST/DELETE       | `/api/v1/meetings/{id}/time`                                    | Log the meeting's time on a task / don't ask again               |

Chat (token and `X-Company`):

| Method          | Path                                                                         | What it does                                                                                         |
| --------------- | ---------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------- |
| GET             | `/api/v1/chat`                                                               | Your chats with unread counts                                                                        |
| POST            | `/api/v1/chat/direct`, `/api/v1/chat/groups`, `/api/v1/chat/rooms`           | Start a direct message (`user_id`), a group (`user_ids`) or a room                                   |
| GET             | `/api/v1/chat/rooms`, `/api/v1/chat/search?q=`                               | Public rooms to join / search your messages                                                          |
| GET/PATCH       | `/api/v1/chat/{id}`                                                          | One chat with its people and pinned messages / rename a room                                         |
| GET/POST        | `/api/v1/chat/{id}/messages`                                                 | Messages and `receipts` (`before`, `thread`) / send one (`body`, `parent_id`, `mentions`, `files[]`) |
| POST/DELETE/PUT | `/api/v1/chat/{id}/members`, `.../members/{user}`, `.../members/{user}/role` | Add people, remove someone or leave, make a moderator                                                |
| POST            | `/api/v1/chat/{id}/join`, `.../archive`, `.../read`, `.../mute`              | Join a public room, archive, mark read, mute                                                         |
| PATCH/DELETE    | `/api/v1/chat/messages/{id}`                                                 | Edit / delete a message                                                                              |
| POST            | `/api/v1/chat/messages/{id}/reactions`, `.../pin`, `.../task`                | React, pin, turn into a task                                                                         |
| GET/PUT         | `/api/v1/chat/settings`                                                      | Company chat settings (Owners and Admins)                                                            |

Send `Authorization: Bearer <token>` and `Accept-Language: ar` or `en`.
Company endpoints take the company's slug in `X-Company`.

## Scripts

| Command                       | What it does                                                                                                                         |
| ----------------------------- | ------------------------------------------------------------------------------------------------------------------------------------ |
| `composer dev`                | Laravel server, queue, logs and Vite together (outside Laragon)                                                                      |
| `npm run dev`                 | Vite dev server                                                                                                                      |
| `php artisan schedule:work`   | Runs the scheduler (timesheet, meeting and due-date reminders, long timer alerts, email digests, file trash cleanup, expired tokens) |
| `npm run build`               | Production build of the frontend                                                                                                     |
| `php artisan test`            | Pest + PHPUnit tests                                                                                                                 |
| `npm test`                    | Vitest tests                                                                                                                         |
| `npm run e2e`                 | Playwright browser tests of the main path, in Arabic and English (build the frontend first)                                          |
| `npm run check`               | Format, lint (incl. the translation rule)                                                                                            |
| `npm run check:rtl`           | Physical left/right utility check                                                                                                    |
| `composer ci:check`           | Everything CI runs                                                                                                                   |
| `php artisan taskora:backup`  | Backs up the database and the stored files (daily in production)                                                                     |
| `php artisan taskora:restore` | Restores the newest backup, or the one named                                                                                         |
| `php artisan taskora:health`  | Checks the database, cache, files disk, heartbeats and the newest backup                                                             |
