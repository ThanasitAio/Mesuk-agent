# CLAUDE.md - AI Behavior & Codebase Guidelines

This file governs how AI assistants (Claude and others) must behave when working on this codebase.
Read and follow every section before writing or suggesting any code.

---

## 0. Happy Realestate Reference Project (MUST READ FIRST)

> **CRITICAL - Before writing any code related to database tables, models, or business logic:**
>
> This agent system shares the **same MySQL database** as the Happy Realestate project at `C:\laragon\www\happyest`.
> You **MUST** read the relevant model or controller in happyest first to understand the actual table schema,
> column names, status values, and business rules before writing or modifying any code here.

### What to check in happyest before coding:

| Task | Read in happyest first |
|---|---|
| Booking status / flow | `app/Models/Booking.php` |
| Property fields | `app/Models/Property.php` |
| Payment record types/status | `app/Models/PaymentRecord.php` |
| Customer fields | `app/Models/Customer.php` |
| Agent fields | `app/Models/Agent.php` |
| Admin actions / status transitions | `app/Http/Controllers/Admin/` |

### Key status values (from happyest - do NOT guess):

**`hr_bookings.status`:** `pending` → `deposit_confirmed` → `confirmed` → `checked_in` → `checked_out` → `completed` / `cancelled` / `rejected`

**`hr_bookings.contract_status`:** `drafting` → `sent`

**`hr_payment_records.payment_status`:** `pending` → `pending_verification` → `paid` / `failed` / `refunded`

**`hr_payment_records.payment_type`:** `deposit` / `processing_fee` / `monthly_rent` / `late_fee`

### Strict rules:

- **Read happyest models/controllers** to verify column names and enum values before using them
- **NEVER modify** any file in `C:\laragon\www\happyest` - read only (the one exception: the work-log / task commands in 0.1, which write only happyest's work-log store, never its code)
- **Only modify** files in this agent project (`C:\laragon\www\agent`)
- If happyest schema contradicts what you assumed, trust happyest

---

## 0.1 Work log, pending tasks, browser test, upload - shared with happyest (user, 2026-10-23)

This app is **ระบบผู้บริหารโครงการ** (`https://www.mesuk.co.th/agent`, used by project managers only). ตัวแทน/นายหน้า (agents/brokers) use happyest, not this app: a request about ตัวแทน pages is happyest work (`[FRONT]`), not `[MEMBER]`. The user is the programmer and reports every day's work to the boss from happyest's `/admin/system` (บันทึกงานประจำวัน + งานที่รอทำ). Work done here goes into the **same** list, tagged `[MEMBER]`. Full rules: happyest `.claude/rules/worklog.md`, `todo.md`, `deploy-package.md` (read them when unsure). Every command below runs from this folder through happyest's wrapper, which finds PHP by itself:

```bash
node ../happyest/scripts/worklog.cjs <draft.json>            # record a finished task (= php artisan worklog:add)
node ../happyest/scripts/worklog.cjs todo list|show N|set N doing|add <draft.json>|reply N...
node ../happyest/scripts/worklog.cjs pending                  # changed files no entry covers (this repo's show as ../agent/...)
node ../happyest/scripts/worklog.cjs deploy [--dry]           # upload package: this repo's files go in its files-agent folder
MSYS_NO_PATHCONV=1 node ../happyest/tests/browser/check.cjs --app=agent --as=manager --clean /dashboard /meters
```

1. **Test every change in a real browser yourself** (the user does not test by hand). The last command above opens this app at 375 + 1280 px logged in as a project manager (`--as=manager` or `manager:<agent_code>`, a one-time SSO link, no password; `AGENT_APP_URL` in happyest's `.env`), screenshots each page and reports JS errors, 4xx/5xx, login bounces, too-wide pages and new errors in this app's `storage/logs`. For click-through flows: `openBrowser({ app: 'agent', as: 'manager' })` from `../happyest/tests/browser/lib.cjs`. Read the screenshots, fix what you find, then say what you opened, at which widths, and what you saw.
2. **Record every finished task that changed files**: write a draft JSON with the Write tool (UTF-8, in your scratchpad; never Thai on the command line) and run the first command. Fields: `title`, `area` `MEMBER` (default from this folder), `brief` = `["[MEMBER] <เมนู/หน้า> <สิ่งที่เพิ่ม/เปลี่ยน>"]` (the user's weekly-report style), `summary` + `details` in plain Thai for the boss (no file names), `type` feature|improve|fix|other, `status` done|wip, `files` (paths in this repo, e.g. `app/Http/Controllers/MeterReadingController.php` - stored as `../agent/...`), `pages` `[{"label", "url": "/meters", "site": "agent"}]`, `images` (the screenshots above, `--clean`, with a `caption`), `deploy` (files/migrations/cache), `tested`, `agent` (your tool's name if you are not Claude Code), and `"todo": [N]` when it finished a pending task. Same task again today = same `id`. Claude Code hooks in `.claude/settings.json` (happyest's `worklog.cjs`) note every file you edit here and stop you once at the end of a turn while one is in no entry.
3. **Text the user pastes from LINE is the instruction itself** - record it, do it, hand back the reply, never ask "จะให้ทำอะไร": `todo list`, then one `todo add` draft with an item per real request (`title`, `request` = the sender's words verbatim, `requested_by`, `requested_at`, `priority` urgent for ด่วน, `area` MEMBER for this app), tell the user the #numbers, do them (`todo set N doing` → work → worklog draft with `"todo": [N]`), questions only the requester can answer = `{"no": N, "status": "waiting", "note": "..."}`, and finish with the `todo reply <numbers>` output in one code block for LINE. "ทำงาน #N" = `todo show N` first and open every image it lists. The SessionStart hook lists the open tasks; `[MEMBER]` ones are this app's, the others are happyest's.
4. **Upload:** the user uploads by hand with FileZilla. `deploy` builds one folder for both projects: drag `files` onto `happyest/` and `files-agent` onto `agent/` on the server, then open `/agent/deploy` on production to clear the cache (and run migrations when the package has `database/migrations/` files). After the upload, `node ../happyest/scripts/worklog.cjs deploy-verify` checks it and closes the tasks.
5. Errors in this app's production `laravel.log` arrive in the same task list as "ระบบผู้บริหารโครงการผิดพลาด: ..." (area MEMBER, code locations `../agent/...` = this repo).

---

## Project Overview

**Laravel 13 HR Agent Management & Audit Logging System**

| Item | Value |
|---|---|
| Framework | Laravel 13 |
| Auth | Custom session-based (HrAgent model, NOT Laravel default User auth) |
| Frontend | Blade templates + Tailwind CSS v4 |
| Build Tool | Vite 8 |
| Database (Local) | MySQL (`happyfra_hw`) - shared with Happy Realestate |
| Database (Production) | MySQL (configured via `.env` on server) |
| Deployment Method | **Manual FileZilla FTP/SFTP - NO CI/CD** |

---

## 1. Build & Development Commands (Local Only)

These commands run **only on your local machine**. Never instruct production to run them.

```bash
# Start full development environment (server + queue + logs + Vite watcher)
composer dev

# Build frontend assets for production
npm run build

# Run database migrations (local only)
php artisan migrate

# Clear all Laravel caches
php artisan optimize:clear

# Full fresh setup (first time only)
composer setup
```

**CSS compilation** - Tailwind CSS is processed by Vite. After any CSS change:
```bash
npm run build   # for production build
# OR
npm run dev     # for local watch mode
```

The compiled CSS output goes to `public/css/`. **Only upload `public/css/` to production**, not source files.

---

## 2. Code Style & Architecture Guidelines

### 2.1 Strict MVC Architecture

This project follows **standard Laravel MVC**. AI must not deviate from this structure:

```
Controllers  →  app/Http/Controllers/
Models       →  app/Models/
Middleware   →  app/Http/Middleware/
Helpers      →  app/Helpers/
Views        →  resources/views/          (Blade templates only)
Components   →  resources/views/components/
Routes       →  routes/web.php            (web routes only, no API routes)
```

**Forbidden patterns:**
- Do not introduce Service classes, Repository pattern, or DTO layers unless explicitly requested
- Do not create new directories under `app/` without explicit user approval
- Do not use Laravel API routes (`routes/api.php`) - this is a web-only application
- Do not use Laravel Livewire, Inertia.js, or any JS framework

### 2.2 Authentication System

This project uses a **custom authentication system**, NOT Laravel's built-in auth:

- **Model:** `HrAgent` (not `User`) - stores agent profiles
- **Auth Check:** `AgentAuthMiddleware` via `auth.agent` middleware alias
- **Session Key:** Check `AgentAuthMiddleware.php` for the exact session key name
- **Route Protection:** Always use `->middleware('auth.agent')` on protected routes

**Forbidden:**
- Do not use `Auth::user()`, `auth()->user()`, or Laravel's `Auth` facade
- Do not add `auth` middleware (Laravel's default) - use `auth.agent` instead
- Do not use Laravel Breeze, Jetstream, Fortify, or Sanctum

### 2.3 Audit Logging (Required for all state-changing actions)

Every controller action that creates, updates, or deletes data **must** call `logSystem()`:

```php
use App\Helpers\LogHelper;

// Inside any controller method that changes state:
LogHelper::logSystem(
    userType: 'agent',
    userId: session('agent_id'),   // use the correct session key
    module: 'Profile',             // module name (PascalCase noun)
    action: 'UPDATE',              // action verb (SCREAMING_SNAKE_CASE)
    description: 'Agent updated personal information'
);
```

- **Module names:** `Auth`, `Dashboard`, `Profile`, `Log` (match existing usage)
- **Action names:** `LOGIN`, `LOGOUT`, `UPDATE`, `CREATE`, `DELETE`, `VIEW`
- Do not write raw `DB::insert()` or `AgentLog::create()` for logging - always use `LogHelper::logSystem()`

### 2.4 Blade Component Usage

Reuse existing components. Do not create raw HTML form inputs when a component exists:

| Need | Use Component |
|---|---|
| Text input | `<x-form.input>` |
| Number input | `<x-form.number>` |
| Textarea | `<x-form.textarea>` |
| Select/dropdown | `<x-form.select>` |
| Date picker | `<x-form.date>` |
| Month-year picker | `<x-form.month-year>` |
| Year picker | `<x-form.year>` |
| Form section wrapper | `<x-form.section>` |
| Button | `<x-btn>` |
| Card container | `<x-card>` |
| Modal | `<x-modal>` |
| Confirm dialog | `<x-confirm-modal>` |
| Data table | `<x-table>` |
| Pagination | `<x-pagination>` |
| Status indicator | `<x-status-badge>` |
| Log action badge | `<x-log-action-badge>` |

All views must extend `layouts.app`: `@extends('layouts.app')`

**Layout shell (user 2026-11-28: "ไซด์บาร์ navbar เหมือนแอดมิน"):** `layouts/app` = happyest admin's frame structure (`layouts/admin` + `admin-layout.css`) but **light**: sidebar + topbar one pale leaf-green frame with dark green text (user 2026-11-28: dark green "ไม่สวยไม่สบายตา" - don't go back to a dark or mid-green frame with white text), content an inset sheet (concave corner + edge line/inner shadow, desktop with the sidebar open), white raised icon squares with green icons, current page = white tile + filled green icon + green bar, collapsible groups (fold state in `localStorage` `agNavFold`), ☰ folds the sidebar on desktop (`agSidebarClosed`) and slides it in on phones (also the bottom bar's "เมนู"), Thai clock. **Every menu is defined once** in the `@php` block at the top of `<body>` (`$navEntries` for the sidebar, `$bottomNav` for the phone bar): add a page there, not as hand-written markup. CSS = `resources/css/layout.css` (classes `ag-*`, unlayered, so it beats Tailwind: a `display` set there overrides `hidden`/`lg:hidden` on the same element - hide such elements in that file). Keep the `data-layout` attributes (`/portfolio` presentation mode hides them).

**Client-side filter dropdowns (Alpine `x-model`, no form submit):** use `<x-form.select :searchable="false" x-model="...">` instead of a raw `<select>`. The `searchable="false"` variant renders a plain native `<select>` and forwards all extra attributes (including `x-model`) via `$attributes`, so it binds directly to an Alpine scope for client-side filtering (e.g. `resources/views/meters/index.blade.php` property-status filter). The default `searchable="true"` combobox variant is for real form fields (GET/POST submission), not Alpine-bound filters.

**Thai text, dates, motion and touch (UX/UI audit, 2026-11-28 - check new code against these):**
- **Font:** IBM Plex Sans Thai everywhere through `--font-sans` (same font as happyest admin). `resources/css/font.css` is the only file with `@font-face` (Thai = the `-stack40` files with raised tone marks, Latin = `-normal`, 400-700, files in `public/css/fonts/ibm-plex-sans-thai/`); `layouts/app` and `auth/login` preload the Thai 400 file (same URL as in `font.css`). Digits in a round badge: add `num-badge leading-none` (`'IBM Plex Sans Thai Num'`, baseline moved down; the plain font draws them 1-2px above centre).
- **Text size floor 12px** (`text-[12px]` / `text-xs`), never `text-[9-11px]` for words. Exceptions: graph axis/bar labels in `portfolio.css` / `meter-portfolio.css` and digits/emoji inside a fixed circle. A bigger label must still fit its box at 375px (check with a phone screenshot: no 2-line buttons, no wider-than-screen rows).
- **Ellipsis boxes cut tone marks** ("ที่ นี้ ทั้ง" reach 1.19em above the baseline, the line box gives less): an unlayered rule in `app.css` gives every `truncate` / `line-clamp-*` element `padding-top: .4em; margin-top: -.4em` (nothing moves). It skips elements with their own `mt-/my-/m-/pt-/py-/p-` class, so write the pair yourself there: `pt-[0.4em] mt-[calc(0.25rem_-_0.4em)]`. A hand-written ellipsis class in `layout.css` goes into its list. Don't fix it with a bigger `line-height`.
- **Thai words + a code in another font (`font-mono`) on one line** (user 2026-12-19, chip "รหัสทรัพย์ R26A" on /slip-alerts/history: "ทำไมแสดงไม่อยู่ระหว่างกัน ... เจอบ่อยมาก"): never make them separate flex items centred with `items-center` (`inline-flex items-center gap-1`): each font puts its baseline at a different height in its line box, so the code hangs ~1px below the Thai. Keep them in one inline line (`inline-block whitespace-nowrap`, or `items-baseline`) and give the code span `leading-none` so it doesn't stretch the line. Plex Thai also sits ~1px high in a `text-xs` pill: a 20px pill (border included) = `px-2 pt-0.5 text-xs leading-4` (measured at 1280 + 375: same baseline, Thai body and code within 0.4px of the middle). Check by ink, not by eye from a 1x screenshot: at scale 4 the ink bottoms of the two parts must match (same baseline) and each part's ink centre must sit within ~0.5px of the box middle (Thai = consonant body, rows >= 30% of the densest row; tone marks pull the full ink up).
- **Dates on screen = พ.ศ.:** `\App\Helpers\ThaiDate::format($date, 'j M Y')` (also `d/m/Y`, `d/m/y H:i`; null = `-`). `->locale('th')->translatedFormat('... Y')` prints ค.ศ. - don't use it for display. Form values, URLs, Excel cells, `ag_logs` text and the invoice sheet (happyest's document format) stay ค.ศ. The flatpickr header year is a พ.ศ. dropdown (`fpThaiYear()` in `layouts/app`).
- **Motion:** animate only `transform`/`opacity`. `app.css` ends with one `prefers-reduced-motion` block for the whole app (0.01ms, so `animationend` still fires: never `animation: none` on something a script waits for, e.g. `Toast.dismiss`); loaders keep spinning with `animate-spin` / `motion-essential`. A new looping decoration gets a still state there.
- **Hover in hand-written CSS** goes inside `@media (hover: hover)` (Tailwind v4 `hover:` already does), so a tap on a phone doesn't leave the hover look behind.
- **Touch targets:** a small button/link gets `tap-target` (invisible `::after`, 44px hit area on touch screens only, layout unchanged) or `tap-target-y` (height only, for buttons inside an input). Not on elements that use `::after` or `overflow-hidden`; a checkbox is wrapped in `<label class="tap-target inline-flex">`, but **not `inline-flex` inside a table cell or next to a text line**: it sits on the cell's text baseline and draws 1-4px high (user 2026-12-18, /late-fees header checkbox 3.9px above "ทรัพย์ / ผู้เช่า"). Header cell = `align-middle` + label `flex items-center`; beside the first line of a block (text-sm code) = label `flex h-5 items-center translate-y-px` (Latin capitals sit ~1px below the line's middle). Check with `inkPair()` at scale 4 (Thai words with stacked tone marks read ~1.5px high there: compare with the digits in a zoom). Pagination on phones shows prev / current / next only (`vendor/pagination/tailwind`).
- **Shell a11y:** skip link `.ag-skip` → `<main id="main-content">`; the ☰ / เมนู / user buttons keep `aria-expanded` in step (`agSyncMenuBtn()`, `toggleUserMenu()`).

### 2.5 Naming Conventions

| Type | Convention | Example |
|---|---|---|
| Controller methods | camelCase | `showLogin`, `updateBank` |
| Route names | dot.notation | `profile.update`, `logs.index` |
| Blade view files | kebab-case | `show.blade.php` |
| Model properties | snake_case | `agent_code`, `pass_decode` |
| CSS classes | Tailwind utility only | Never write custom CSS except in `app.css` |
| DB table names | snake_case, plural | `ag_logs`, `hr_agents` |

### 2.6 Database

- **Migration naming:** `YYYY_MM_DD_HHMMSS_description.php` - use exact timestamp format
- **Table prefix - STRICT RULE:**
  - Tables owned by this agent project **MUST** be prefixed `ag_` (e.g., `ag_logs`, `ag_agents`, `ag_commissions`)
  - Tables from the happyest project use `hr_` prefix - read-only, never create or alter
  - Laravel framework internal tables (`migrations`, `users`, `sessions`, `cache`, `jobs`) keep their standard names - they are infrastructure, not business tables
  - **NEVER create a new agent business table without the `ag_` prefix**
- Always use Eloquent ORM. Do not write raw SQL queries unless absolutely required for performance
- Foreign key columns follow convention: `{model}_id` (e.g., `user_id`, `agent_id`)

**Current agent-owned tables (as of 2026-11-17):**

| Table | Model | Purpose |
|---|---|---|
| `ag_logs` | `AgentLog` | Audit log for all agent actions |
| `ag_meter_readings` | `MeterReading` | Water/electric meter readings |
| `ag_commission_items` | `AgCommissionItem` | ค่าคอมมิชชั่น one line each (task #163): `management` / `lister` / `finder_monthly` / `leader` = % of one month's rent (one per rent `hr_payment_records` row), `finder` = one-time per booking, `manual` = added by accounting. Written only by happyest (`AgentCommissionService::sync()`); `payout_id` set = frozen |
| `ag_commission_payouts` | `AgCommissionPayout` | ใบค่าคอม per person per month: `issued` (เปิดใบ, items frozen) → `paid`; `cancelled` kept as history. Written only by happyest admin |
| `ag_commission_rates` | `AgCommissionRate` | Management-fee % per person (`property_id` 0) or per property; none = 2.0% (happyest `AgentCommissionService::DEFAULT_RATE`) |
| `ag_commission_property_settings` | (happyest model only) | แบบค่าคอมของทรัพย์ that accounting confirmed (`managed` / `company` / `consign` / `none`) + chosen ผู้นำทรัพย์; no row = happyest guesses. Created by this repo's migration `2026_11_18_000001` |
| `ag_manager_sso_tokens` | (none, query builder) | One-time login links into happyest's agent pages for ต่อสัญญา (sha256 of the token, 120 s, single use; read and claimed by happyest `AgentAppSsoController`). Migration `2026_12_14_000001` |

**ค่าคอมมิชชั่น (`/commissions`, task #163):** view only - everyone sees only their own. **This app no longer calculates anything:** happyest builds every line (`App\Services\AgentCommissionService`, rule file `.claude/rules/agent-commissions.md` there) when its admin list opens and every 15 minutes (`agent-commissions:sync`); the page shows the time of the last run (`hr_settings` `agent_commission.synced_at`). `App\Helpers\CommissionLedger` here only groups items into statement months and labels them - keep `statementMonth()`, `KINDS` and `describe()` in step with happyest, and never add calculation back. Accounting edits amounts, adds lines/ยอดยกมา, sets rates, confirms each property's แบบค่าคอม, opens the ใบ (PDF) and records the transfer in happyest admin `/admin/agent-commissions`. A happyest admin who came in by SSO (`session('agent_sso_admin_id')`, cleared on normal login) sees a link to that page. Rules (paper form FM-MKT-03-13 + memo 6 Oct 2026, user 2026-11-18): managed = manager 2% + finder 2% monthly; company = finder once (1 yr = 1 month, 3 yr = 2, under 1 yr = months x 5%); consign = lister 2.5% + finder 2.5% monthly; all = team leader (finder's direct referrer) 0.5% monthly; finder/lister/leader only for contracts whose first lease of that tenant on that property starts on/after 2026-10-06; WHT 3%.

**วิเคราะห์พอร์ตทรัพย์ (`/portfolio`, user 2026-11-28):** the same page as happyest `/host/portfolio` (owner page, CEO #228; rules: happyest `.claude/rules/owner-portfolio.md` + `property-overview.md`) for the properties whose `manager_agent_code` is this manager (published, not deleted, not `is_test`); read-only, menu for managers only. Numbers come from `App\Helpers\PortfolioOverview`, a copy of the parts of happyest `PropertyOverviewService` (+ `PropertyVacancyService::stayVacantSince`, `PropertyStatsService::forProperties`) the owner page reads, same function names; verified byte-identical against happyest's own `build()` for all 9 managers on 2026-11-28. When happyest changes those rules, change the copy too and re-compare (run both `build()`s on one `manager_agent_code` and diff). Look = this app, not happyest (see "Copied happyest pages" below): `resources/css/portfolio.css` (started from happyest `owner-portfolio.css`, re-skinned 2026-11-28) + `resources/views/portfolio/partials/script.blade.php` (happyest `owner-portfolio.js`, inline; its Blade comment must not contain `@` + directive names, Blade extracts verbatim blocks before comments). Presentation mode hides the layout parts marked `data-layout`. Intended differences from happyest: owner wording → manager wording, links go to happyest's public listing page, the card re-enter stagger is capped at 8 (a 126-card list made a skyline jump land on a blank card), and the page un-hides itself if the script never ran (`window.opfBooted`).

**วิเคราะห์พอร์ตมิเตอร์น้ำ/ไฟ (`/meter-portfolio` + `/meter-portfolio/{id}`, user 2026-11-28):** the same pages as happyest `/meters` + `/meters/{id}` (มิเตอร์น้ำ/ไฟของฉัน, owner view; rules: happyest `.claude/rules/customer-meters.md`) for the properties whose `manager_agent_code` is this manager (not deleted, `is_utility_metering_enabled`; no `is_test` filter, like happyest's member side); read-only, menu for managers only, another manager's property = 404, meter photos through the existing `meters.image` route. Numbers come from `App\Helpers\MeterPortfolio`, a copy of happyest `CustomerMeterService` (+ `MeterOverviewService` constants/`monthLabel()`, `UtilityInvoiceBillingRowService::billingBookingsByMonth()`), same function names; a manager gets happyest's owner role (every month, มีผู้เช่า/ว่าง strip, baseline only within one tenancy). Verified byte-identical against happyest's own service for all 9 managers on 2026-11-28 (ids, groups, project charts all/electric/water, 866 unit pages): when happyest changes those rules, change the copy and re-compare the same way. Look = this app, not happyest (see "Copied happyest pages" below): `resources/css/meter-portfolio.css` (started from happyest `customer-meters.css`, every rule under `.cm-page` because `/commissions` has its own `.cm-hero`/`.cm-chip`) + views `resources/views/meter-portfolio/` (scripts inline; `partials/icon-align.blade.php` = happyest `icon-label-align.js` limited to the page). Odometer digits use `IBM Plex Sans Thai Num` (declared in `resources/css/font.css`) so they sit centred on the drums. Intended differences besides the look: manager wording (ทรัพย์ในความดูแล, chip ผู้บริหารโครงการ), invoice links → `tenant-invoices.index`, no role chip on cards. happyest bug found 2026-11-28: its `font-ibm-plex-sans-thai.css` header comment contains `admin/*/print*`, whose `*/` ends the comment early and swallows the Thai-400 `@font-face`, so happyest draws regular Thai with the 500 face.

**สัญญาใกล้หมด 3 เดือน (`/dashboard` card + topbar chip on every page, managers only, user 2026-11-30):** happyest admin's "สัญญาใกล้หมด (2 เดือน)" rule (`Booking::scopeContractExpiringSoon()`: `AREA_HOLDING_STATUSES` + `check_out` today..+N months `addMonthsNoOverflow`, no `is_test`) for the properties whose `manager_agent_code` is this manager, but N = 3: the first month (2-3 months left) the manager contacts the tenant about renewal, the last 2 months admin does marketing (user 2026-11-30; never word it as "before admin sees it"). `App\Helpers\ExpiringContracts` (+ copies of `renewalNotice()` / `attachNextContracts()` / `monthsDaysBetween()`); the alert number "ยังไม่ต่อสัญญา" = contracts with no confirmed next contract (`needs_talk`), cached 5 min per manager for the topbar (`alertFor()`, the dashboard refreshes it). Verified identical to happyest's own scope + `contractCountdown()` + `renewalNotice()` for every manager (2-month part) on 2026-11-30: when happyest changes those rules, change the copy too.

**ต่อสัญญาเอง (`/renewals/{booking}`, user 2026-12-14: "สัญญาใกล้หมด สามารถทำใบเสนอราคา การจองและสัญญาเช่าได้เอง ... ไม่ต้องถามแอดมินว่าทำไง"):** each row of the สัญญาใกล้หมด card has a "ต่อสัญญา" button (or the next step: จองต่อสัญญา / ทำสัญญาเช่า, from `RenewalSteps::progressFor()`) to a 3-step page: 1 ออกใบเสนอราคาต่อสัญญา, 2 จองต่อสัญญา, 3 ทำสัญญาเช่า, with the renewal rules, the old contract and the state of each step read from the shared DB (`App\Helpers\RenewalSteps`: latest renewal quote = `pricing.renewal.booking_id`, the next contract, its `hr_lease_contracts` row). **The documents themselves are made in happyest's agent pages, not here** (money rules stay in one place: happyest `ManagerRenewalService`, rule in happyest `.claude/rules/quotations.md` "ต่อสัญญาโดยผู้บริหารโครงการ"): every button goes through `renewals.go` (`RenewalController::go()`, target only from `build()['links']`), which writes a one-time token to `ag_manager_sso_tokens` (120 s), logs `Renewal`/`CREATE` and redirects to happyest `/agent/sso/{token}`; the page opens it in a new tab and "อัปเดตความคืบหน้า" reloads. **Also from `/bookings/{id}` at any time** (user 2026-12-17, not only inside the 3-month window; happyest `resolve()` has no time limit): hero button from `BookingInfoController::renewal()` (= happyest admin's `renewal-action` bar), only on open bookings (`deposit_confirmed`/`confirmed`/`checked_in`/`checked_out`) that `build()` doesn't block, links to `/renewals/{id}?from=booking` (back link returns to the booking). Its label and `progressFor()` say "ทำสัญญาเช่า" / "จองต่อสัญญา" only when the manager has that link; a renewal booked by admin = "ดูการต่อสัญญา" + "รอทีมงานทำสัญญาเช่า" (not the manager's to-do). Someone who came in by admin SSO sees the page without the buttons and a link to the booking in happyest admin. Paths/fields used from happyest (`agent/quotations/{property}/create?renew=`, `agent/quotations/{id}`, `agent/bookings?search=`, `agent/contracts`) must follow happyest when it renames them. Click-through test with both apps on a DB copy: happyest `tests/browser/sandbox.cjs` + this app on `php -S` with `DB_DATABASE`/`APP_URL`/`HAPPYEST_APP_URL` env overrides (no config cache here, so env wins).

**ข้อมูลในความดูแล (`/property-info` + `/bookings`, user 2026-12-16: "ให้แสดงอย่างเดียว ไม่สามารถเพิ่ม แก้ไข และลบได้ ... ถ้าไม่ถูกต้องหรือต้องการแก้ ให้แจ้งแอดมินนอกระบบแทน"):** own menu group, managers only: every detail of each property (and every booking of any status) whose `manager_agent_code` is this manager, so they can check it. **Never add a create/edit/delete/"แจ้งแก้ไข" form here** (GET routes only; the notice `x-readonly-note` tells them to contact admin and copies the reference text). **The one exception is attaching a slip on `/bookings/{id}`** (user 2026-12-16: "ถ้าเปิดใบแจ้งหนี้แล้วถ้ายังไม่แนบ สามารถแนบในนี้ได้เลย"): a bill with an approved invoice, `pending` or `failed` (= "แนบใหม่"), that passes `canUploadSlip()` on a booking with `tracksOutstanding()` gets a button in its payment row (ended contracts included, unlike `/properties`). It opens the same popup as `/properties/{id}` (`properties/partials/slip-modal`, one file for both pages) and posts to `billing.slip.upload`; because amounts are shown next to an attach button, `show()` first asks happyest to refresh the invoices (`HappyestInvoiceBridge::prepareSlip(..., 'view')`, only when there is a bill to attach). Cancelling a slip stays on `/properties`. Scope = `App\Helpers\ManagedAssets::properties()` / `bookings()`: not deleted, not `is_test`, every listing status including archived; another manager's id = 404. `/properties` (แนบสลิป) is a different page and keeps its own routes. Labels and rules are copies of happyest admin: `App\Helpers\PriceTerms` (= `PropertyPriceTerms::forProperty()`) and `ManagedAssets` (area label, land type, ค่าบริหาร label, contract length, current tenant, payment totals, status names). Verified identical for all 324 properties / 365 bookings of the 9 managers on 2026-12-16 (the only intended difference: a tenant "เข้าใช้พื้นที่ · หาผู้เช่าใหม่" still counts as the current tenant): when happyest changes those rules, change the copies and re-compare. A field nobody filled shows the amber pill "ยังไม่ระบุ" (`x-missing`, through `x-info-row`; `none="ไม่มี"` = gray, for things that are fine to be empty). **Amber on these pages means only that**: "ไม่รวม · ผู้เช่าจ่ายเพิ่ม" is plain text. The same rule lives in `ManagedAssets::missingFields()` / `missingBookingFields()` (list pill, "ข้อมูลยังไม่ครบ N" amber filter button next to the tabs on both lists, summary box; nothing missing = green "ข้อมูลครบ" chip in the filter's place, so the check is visible; bookings count only `HOLDING_STATUSES`, like the detail page): a row without `none` needs `field="<key>"` and a line in that helper; **show only what happyest admin's property/booking page shows** (user 2026-12-16: "ลักษณะที่ดินไม่มีนะ เอาออก ... ตรวจสอบจากฝั่งแอดมินได้ ไม่ใช่อยากแสดงอะไรก็แสดง"): before adding a row, find its input or display in happyest `admin/properties/show` / `admin/bookings/show` and use admin's label. Not shown: ประเภทที่ดิน (`land_type`, internal setting in admin's ค่าบริหาร tab), เช่าขั้นต่ำ/สูงสุด and `side_area` ตร.ม. (no admin input), `structure_size` / `floor_load_ton_per_sqm` (user: "ไม่มีนะไม่ต้องแสดง"), the booking's `payment_due_day` (each payment row has its due date); `actual_move_in_date` only as "เข้าใช้พื้นที่จริง" when it differs from `check_in` (= admin's booking table). **Amber only for what admin requires (*) or flags itself** (`PropertySetupCheckService`: หัวบิล, ค่าเช่า, รูป, หมุด, ค่าบริหาร, ภาษีที่ดิน ฿0, no active meter, meter price, ที่อยู่จัดส่ง when metering is on) + ชื่อทรัพย์/ประเภท/ขนาดพื้นที่/ที่อยู่/คำอธิบาย (admin *) and the tenant's name; admin "(ไม่บังคับ)" = gray "ไม่ได้ระบุ": รหัสทรัพย์, กลุ่มทรัพย์, พื้นที่สี, โฉนด, เลขที่ดิน, เจ้าของทรัพย์, tenant phone/email/tax ID/address. **Two property groups are special on `/property-info` (user 2026-12-17):** a listing `archived` (เก็บถาวร) or area status `future_project` (โครงการในอนาคต) shows no current tenant (list cell and the detail page's tenant card / end-date tile = "-", no "ว่างมา ..."; `ManagedAssets::hidesTenant()`, money matters of its bookings still show through NextSteps), and **both have no "ข้อมูลยังไม่ระบุ" at all** (`ManagedAssets::hidesMissing()`; user 2026-12-17, shown archived R08A still carrying the amber pill: "ทำไมยังแสดงอยู่" - do not narrow it to one group again): `missingFields()` returns nothing for them, so the list pill, the filter button, the menu count and the detail summary all agree; on the detail page `x-missing` prints a gray "-" through the shared `$hideMissing`, and the "ข้อมูลหลักครบ" chip/line is left out too. Rendered all 324 + 365 pages after this on 2026-12-16 (no errors). Not shown on purpose: the owner's rent payout amounts, owners' tax IDs and bank accounts, management-contract consent data; attached contract files are listed by name only.

**วันที่โอนในการแนบสลิป (user 2026-12-17: "ผู้บริหารโครงการบางคน...ปล่อยหลายวัน ระบบเลยคำนวณและคิดตามวันที่แนบ มันเลยผิด"):** happyest's late fee (`LateFeeService`) counts up to `paid_at` = the "วันที่ลูกค้าโอน" typed in the slip popup (`properties/partials/slip-modal`, used by `/properties/{id}` and `/bookings/{id}`). **Never default it to today**: managers who attached days later left the default and tenants were fined up to the attach day (payment record 8195: due 5 Nov, bank 5 Nov, typed 11 Nov). It starts empty, is cleared on every open, can't be sent empty, shows the due date + the last fee-free day, and an amber "ลูกค้าจะมีค่าปรับล่าช้า N วัน" when the chosen date is past it; the success message repeats the recorded date. Dates come from `HrPaymentRecord::lateFeeFreeUntil()` (popup data key `late_fee` in both builders, built on `LateFees::calculate()`), verified identical to happyest's grace end for all 8,062 unpaid rent/utility bills on 2026-12-17. The real fix (use the bank's slip date from Slip2Go `hr_slip_checks.slip_at` instead of the typed date, show admin the transfer date, re-check fees issued before the slip) is happyest work, task #328; old wrong fees = task #327.

**ค่าปรับล่าช้า (`/late-fees`, menu งานประจำเดือน, managers only, user 2026-12-17: "ทำอีกหน้าได้ไหมหรืออีกเมนูนึง"):** every rent/utility bill of the manager's bookings (`ManagedAssets::bookings()` + tracksOutstanding, **minus every cancelled booking**, user 2026-12-17: "ถ้ายกเลิกแล้วไม่ต้องแสดงรายการเลย ปรับฝั่งแอดมินด้วย"; happyest admin's lists still show them until task #334 changes `rent/utilityLateFeeQuery()` the same way) that happyest admin's late-fee list holds: todo (late, not deferred/waived), charged (`late_fee_deferred`), waived. Tabs: รอทีมงานตรวจสลิป (`pending_verification`), ยังไม่ชำระ, ชำระแล้ว, ออกใบค่าปรับแล้ว, ไม่คิดค่าปรับ. **A bill whose rent/utility invoice for that month is not approved yet is not in the list at all** (user 2026-12-19: "ถ้าไม่ได้ออกใบแจ้งหนี้ค่าเช่าหรือน้ำไฟแปลว่าไม่ได้เรียกเก็บ ไม่ต้องแสดงให้ทำ ปิดเงื่อนไขนี้เลย"; 249 rows then): `LateFees::billed()` (approved `hr_invoices` of the type, `billing_month` = `invoiceKey()`), applied to todo rows in `rows()`, so tabs, hero, menu count and dashboard follow; ออกใบค่าปรับแล้ว / ไม่คิดค่าปรับ rows stay as history; `issue()` refuses such a bill; restoring a waived one says it won't come back to the list (popup flag `unbilled`). This app's rule only: happyest admin's late-fee list does not look at invoices. **รอบเดือน** (user 2026-12-17: "ต้องแยกรอบเดือน"): bar under the tabs, `?month=YYYY-MM` = the bill's due month (= the month in `getBillLabel()`), filters the tab counts and the list; "ทุกเดือน" (default) sorts newest month first with a header row per month (`late-fees/partials/month-head`: bills + fee total of the whole month in that tab); the "ต้องตรวจวันที่โอน" button counts every month (= menu count) and drops the month. Each row: due, last fee-free day, typed transfer date, attach date + who, Slip2Go bank date (`hr_slip_checks.slip_at`, chip red "ธนาคารบอกว่าโอน X" / green "ตรงกับธนาคาร" / amber "ตรงกับวันที่แนบ"), estimated fee (and the fee by the bank date when it differs). **Rules = `App\Helpers\LateFees`**, a copy of happyest `LateFeeService` (settings, start = due or later invoice `issued_date`, grace, per-group rate, per_day/once, states, late-fee invoice key), verified identical for all 1,014 rows of every manager on 2026-12-17 (state, late days, amount, grace end, late invoice, late record): when happyest changes those rules, change the copy and re-compare. **Managers issue late-fee invoices themselves** (user 2026-12-17: "ผู้บริหารโครงการสามารถทำได้เหมือนแอดมินเรื่องการทำใบแจ้งหนี้ค่าปรับ โดยที่ไม่ต้องรอบัญชีมาทำ"; late fees only, never rent/utility invoices): button "ออกใบค่าปรับ" on rows with `issuable` (state todo, booking not cancelled/rejected/completed, transfer date not waiting to be checked); a todo row without it says why under its buttons (`issue_block` = booking status or `check`; user 2026-12-17 asked "ทำไมบางรายการออกใบค่าปรับไม่ได้ ขอเหตุผล"). The closed-booking block is this app's own rule: happyest admin's list still has "คิดค่าปรับ" on cancelled/completed bookings (only the customer side hides their fees), so managers are told to ask admin; cancelled rows no longer reach the list, so in practice the reason shows for completed bookings and `check` opens `late-fees/partials/issue-modal` = admin's late-fee popup (เริ่มคิดค่าปรับตั้งแต่วันที่ · คิดค่าปรับถึงวันที่ · จำนวนค่าปรับ, recalculated when a date changes, amount editable; `LateFees::calculate(..., $endDate, $startDate)` = happyest `calculate*LateFee` with a chosen start, verified identical on 9,489 bills 2026-12-17). `LateFeeController::issue()` → `HappyestInvoiceBridge::issueLateFee()` = signed `POST {HAPPYEST_APP_URL}/api/agent-bridge/late-fees/issue` `{agent_code, record_id, end_date, start_date?, amount}` → `{ok, message, invoice: {id, code, type, total, due_date}}` (happyest #331 `AgentLateFeeBridgeController`, same `apply*LateFee()` as admin: typed amount issued as is, approved at once, `hr_invoices.created_by_agent_id` = the manager = "ผู้วางบิล" on the PDF). happyest's Thai error message is shown inside the reopened popup. The page never calculates money differently from happyest. **Charged rows show who opened the late-fee invoice and when** (user 2026-12-19, admin-issued too: `LateFees::issuer()` = happyest `Invoice::issuerLabel()` order, created_by admin → created_by_agent_id → the late record's created_by_type/name; "โดยคุณ / โดย <manager> / โดยแอดมิน <name>" via `byLabel()`). **Managers withdraw issued late-fee invoices themselves** (user 2026-12-19: "เมื่อเปิดใบแจ้งหนี้ค่าปรับแล้ว สามารถถอนใบแจ้งหนี้ค่าปรับได้"): "ถอนใบค่าปรับ" on every charged row whoever issued it (`withdrawable`; not when the late record is `paid` / `pending_verification` / `partially_paid` = `LateFees::WITHDRAW_LOCKED_STATUSES`, the row says why; not for an admin who came in by SSO), popup `late-fees/partials/withdraw-modal` with a required reason (min 3, = happyest invoice delete), POST `late-fees.withdraw` (`{record}` = source bill + `late_record_id`). `LateFeeController::withdraw()` = happyest `AdminRent/UtilityLateFeeController::revert()` + `LateFeeService::revertLateFee()` done on the shared DB (no bridge, like waive): reset the source (`late_fee_amount` 0, `late_fee_applied_at` null, `late_fee_deferred` false), matching late-fee invoice → happyest trash (`hr_trash_records`, `trashable_type` `App\Models\Invoice` so admin can restore it, reason "ถอนค่าปรับ <PAY> - ลบใบแจ้งหนี้ <INV> ที่คู่กัน · เหตุผล: <reason> (ผู้บริหารโครงการ <name> ถอนเอง)", 90 days) + `deleted_at`, late record soft-deleted, three `hr_audit_logs` rows like admin's with `new_values.by_type agent_manager`, `by_code`, `by_name`, `reason`; the bill goes back to its todo tab. **Tab "ประวัติการถอนใบ"** (user 2026-12-19: "เพิ่มประวัติการถอนใบแจ้งหนี้หรือการลบเพื่อให้ทราบ"; key `history`, not in `LateFees::TABS`, never the default tab) = `LateFees::history()`: every `hr_trash_records` row of `hr_invoices` whose reason starts "ถอนค่าปรับ" (admin's and managers' withdrawals; the row stays after purge, disappears on restore) for the manager's bookings, invoice from `original_data`, source bill via the late record code in the reason, withdrawn by = our audit (`by_type agent_manager`) else trash `deleted_by` admin; reason = ours or the text after " · เหตุผล: " (admin's revert has no reason = "ไม่ได้ระบุ"); grouped by the bill's due month like the other tabs (`partials/history`, month header counts "ใบ"); a bill that had an invoice withdrawn shows "เคยออกใบ X · ถอนแล้ว <date>" (link to the tab) in its bill cell. Verified 2026-12-19: all 13 withdrawn invoices of the local DB land in the right manager's history; click-through on a sandbox DB copy (withdraw an admin-issued invoice, DB rows checked) at 1280 + 375. **Managers waive fees themselves** (user 2026-12-18: "ต้องเพิ่มปุ่มไม่คิดค่าปรับบางรายการ และทั้งหมดของเดือนนั้นด้วย"): on every todo row (`waivable`, closed bookings included) a "ไม่คิดค่าปรับ" button, a checkbox (select some / "เลือกทั้งหน้านี้", then the floating bar) and on each month header "ไม่คิดค่าปรับทั้งเดือน (N)" = every todo bill of that month **in the tab being viewed, all pages** (month headers now show also when one month is picked); with ทุกเดือน selected, "ไม่คิดค่าปรับทั้งหมด (N)" next to the tab note = every todo bill of the tab, all months and pages (user 2026-12-18: "ถ้าทุกเดือน ก็ต้องไม่คิดทั้งหมดได้"), the popup heading names the range, tab and search; one popup `late-fees/partials/waive-modal` lists the bills + total, optional reason. `LateFeeController::waive()` (`ids` = one comma-separated field, max 3000: `ids[]` would be cut silently past PHP `max_input_vars` 1000) = happyest `LateFeeService::waiveSourceLateFee()` per bill, done here on the shared DB (no bridge): lock, already charged = skipped, already waived = skipped, sets `late_fee_waived` + `late_fee_waived_at` (`late_fee_waived_by` stays null: it is an admin id) and writes `hr_audit_logs` `rent_late_fee.waive` / `utility_late_fee.waive` with `new_values.by_type = agent_manager`, `by_code`, `by_name`, `reason`, so happyest admin's lists move it to ไม่คิดค่าปรับ. `LateFees::waivers()` reads that log back (`hr_audit_logs.record_id` is varchar, also holds codes like `BK-...`: always compare it with strings) (its `late_fee_waived_at` must equal the bill's) to show "โดยคุณ / โดย <manager> / โดยแอดมิน <name>" + date + reason on the ไม่คิดค่าปรับ tab; **"กลับมาคิดค่าปรับ" (`restoreWaive()`, = `restoreSourceLateFee()`, audit `*.unwaive` with `by_*` + `reason`) for every waived bill, whoever waived it (you, another manager, admin)** (user 2026-12-18: "ไม่คิดค่าปรับ สามารถย้อนสถานะได้ เผื่อกรณีกลับมาคิด"; every waived bill then was admin's bulk waive of 27 Jul 2026, so the earlier "only your own" rule showed no button at all): same shapes as waiving on the ไม่คิดค่าปรับ tab (row button, checkboxes + floating bar, "กลับมาคิดค่าปรับทั้งเดือน (N)", "...ทั้งหมด (N)" with ทุกเดือน) through one popup `late-fees/partials/waive-modal` (`$bulk` = `waive` on the todo tabs / `restore` on that tab, `openLateFeeBulk()`), POST `late-fees.restore` with `ids` (comma field) + optional reason; the popup lists who waived each bill, the fee that comes back, closed contracts (manager can't issue) and bills that still have a late-fee record (go back to ออกใบค่าปรับแล้ว); the success message names the tab each bill went to. Not for an admin who came in by SSO. No button when happyest's column is missing (`LateFees::issueReady()`) or for an admin who came in by SSO (`agent_sso_admin_id`, like `/renewals`); the browser test tool always logs in that way, so a click-through test must drop that session key first (session files in `storage/framework/sessions` are JSON: after the first page, remove `agent_sso_admin_id` from the newest file with that `agent_code`). The other write: "ตรวจ/แก้วันที่โอน" (`late-fees.transfer-date`), only while the bill is `pending_verification`, the fee not deferred/waived, and the **last** slip batch was uploaded by `agent_manager`; it sets that batch's `transfer_date` + `paid_at` (time kept), appends `{from,to,by_*,at}` to the batch's `transfer_date_checks` (same date = "ยืนยัน", stops the amber flag), logs `LateFee`/`UPDATE`. Anything else = "แจ้งแอดมิน". Menu count `latefee` (`MenuCounts` via `LateFees::checkSummary()`, rows loaded with `rows(..., forMenu: true)`) = **every todo bill, all months = the hero's "บิลรอคิดค่าปรับ"** = tabs รอทีมงานตรวจสลิป + ยังไม่ชำระ + ชำระแล้ว (user 2026-12-18: "เพิ่มจำนวนตัวเลขที่ ยังไม่ชำระเกินกำหนด และยังไม่เปิดใบแจ้งหนี้ค่าปรับ", then "ต้องรวมกับชำระแล้ว"; รอตรวจ is in too so a bill doesn't drop out when its slip is attached and come back once checked). Rows to check (bank mismatch, or typed = attach day with no bank result and not confirmed yet; `?check=1` lists them) are inside รอตรวจ, so they are not added twice; the tooltip names each part. Red when any unpaid row or a bank date differs. An unpaid bill may also count in แนบสลิป: different matter (here = issue or waive the fee). Verified menu = page for all 10 managers on 2026-12-18.

**Layout of those detail pages (user 2026-12-16, shown the blank area under a shorter column: "ปรับทั้งหมด ให้ได้ 10/10"):** hero → `x-attention` (overdue, slips waiting, contract ended, missing fields; each line jumps to its spot) → `x-readonly-note` → sticky `x-section-nav` → `x-info-columns` → full-width cards. Two columns never end at different heights: both stretch and the slack is shared by every `x-info-row` (`--rows` in `x-info-card`), so keep the two sides roughly equal in rows (worst stretch now 13px a row) and put content of unpredictable height (photos, description, payments) in a full-width card below. `$sections` follows the card order in the HTML. In-page links use `data-jump` (scrolls below the bar, green frame for 2.6s, no history entry, so "กลับ" still returns to the list). Traps met: `sr-only` (absolute) inside an `overflow-x-auto` box without `relative` widens the whole page on phones (measure `innerWidth`, not `scrollWidth - innerWidth`); Chrome cancels a smooth `scrollIntoView` when another element scrolls, use `window.scrollTo`. Horizontal pill bars = `x-scroll-tabs` (faded edge where there is more).

**Secretary layer on those pages: whose move + what next (`App\Helpers\NextSteps`, user 2026-12-16: "ช่วยเรื่องความฉลาดของระบบเหมือนมีเลขา ... ปรับให้ได้ 10/10"):** every open matter of a booking gets a `need` (`NEEDS`, in the order to deal with them: rejected, chase, ended, expiring, deposit_late, noinvoice, admin, unlisted, incomplete, deposit, awaiting, verify) and a **who** (`WHO`: คุณต้องทำ / รอแอดมิน / รอผู้เช่า / รอบัญชีตรวจ). Bills come from `bill()`, the booking's one step from `step()` (a copy of happyest admin `bookings/show` `$bkGateStep` order: final invoice, deposit confirm/verify/rejected/late, contract, move-in, ended (released or not, next contract), expiring (renew price, +3% bucket, `RenewalSteps` progress)). Key rules: a bill past due **without an approved invoice is admin's move** (`noinvoice` / `invoice_pending` / `reissue` / `locked`), never "ผู้เช่าค้าง": indigo, not red, in the payment row, the pay summary, the section badge and the property tenant card (the manager must not chase a tenant who has no bill); `chase` = invoice approved, unpaid, past due; a booking still `pending` shows only its deposit step (rent bills = gray "รอมัดจำก่อน"); a deposit past due is the manager's move (`deposit_late`: call/email the tenant, copy a cancel request to admin; the system never cancels by itself); bills not due within `SOON_DAYS` are skipped. `finalInvoices()` = a batch copy of happyest `BookingFinalInvoiceService::pending()` (verified identical for all 53 closed bookings of the 9 managers on 2026-12-16); list counts include a final invoice only when the contract ended within `FINAL_RECENT_MONTHS` (older pre-system months still show on the booking page, as in admin). `forManager()` (lists) is cached 120 s under a key with today + MAX(updated_at)/COUNT of `hr_bookings`, `hr_payment_records`, `hr_invoices`, so any change shows at once. **No "งานที่ต้องจัดการ" card on the lists and no "งานของคุณ" button/panel in the top bar** (both built 2026-12-16, removed 2026-12-17, user: "ตัดฟีเจอร์นี้ออก เพราะงง" - don't bring back a summary/to-do card or a task panel). Lists keep `?need=<key>` (reached from dashboard links, e.g. `?need=chase`; filters and sorts by days late, shown as a "เฉพาะ: ..." chip) and the "ข้อมูลยังไม่ครบ" button (`?incomplete=1`). **Rows (user 2026-12-17, shown the status column: "ดูสถานะแล้วงง"):** a booking row's status cell = the booking status badge only (no who chip, no "คุณต้องทำ" / "อีก N เรื่อง"); money matters live once, in the payment cell (`bookings/partials/pay`, also on the property page's booking list), one plain line each: red "ค้างชำระ N รายการ ฿X" / "สลิปถูกปฏิเสธ N รายการ" / "เลยกำหนด N รายการ" / "มัดจำเลยกำหนด", indigo "รอแอดมินออกใบ N รายการ", blue "รอตรวจสลิป N รายการ". The property list keeps one plain sentence per row (`x-need-chip` = coloured dot + `rowLabel()` text that says who it waits for, e.g. "รอแอดมินออกใบแจ้งหนี้"). Never show the same matter twice in one row. Detail pages: `NextSteps::attention()` feeds `x-attention` (who chip, bill lines, actions: jump to the row, แนบสลิป, ต่อสัญญา, tel:/mailto: the tenant, copy text to the tenant or to admin) + a green "nothing pending" line. The property page adds the other bookings of the property and, when vacant, vacant-since + 30-day views/contacts (`PortfolioOverview`) or "ว่างแต่ไม่ได้ประกาศ" (admin). Clipboard script = `components/partials/copy-script` (shared by `x-readonly-note`, `x-attention`). **Wording/UX (user 2026-12-16: "จัด UXUI ... ต้องเฟรนลี่กับผู้ใช้และเข้าใจง่าย"):** the manager's chip says "คุณต้องทำ" (not "ตาคุณ"); every need has a plain `todo` sentence (what to do, or "ยังไม่ต้องทำอะไร"); `NextSteps::summaryFor()` (cached 5 min per day; `/bookings` and `/property-info` overwrite it with `rememberSummary()`) now feeds only the dashboard; with the สัญญาใกล้หมด chip the clock stays in the row (`ag-topbar--busy`), it overlapped the chip when centred. **Order in the bar = ชื่อหน้า → นาฬิกา → ชิปสัญญาใกล้หมด → ผู้ใช้** (user 2026-12-17: "ต้องแสดงสลับกัน" / "ย้ายสลับการแสดง", shown the chip left of the clock: the two **swap places**, the chip now sits next to the user button; it is NOT a timed alternation - I built a 5-second fade-swap first and it was a misreading, removed). Keep the clock before the chip in `layouts/app`. **Dashboard uses the same rule:** the "ผู้เช่าค้างชำระ" stat card, the hero chip and the automation row count `chase` (invoice approved, unpaid) and link to `/bookings?need=chase`, bills without an invoice show as "+ ยังไม่ออกใบ N (รอแอดมิน)"; the สัญญาใกล้หมด card's "ค้างชำระ" chip counts `chase` too (`DashboardController` overrides `overdue`, adds `held` = indigo "ยังไม่ออกใบ N · รอแอดมิน"), `ExpiringContracts::overdueByBooking()` itself stays a copy of happyest. Rendered every list/filter/detail page of the 9 managers after this on 2026-12-16 (no errors). When happyest changes a rule copied here (gate steps, final invoices, renewal), change `NextSteps` too.

**Menu counts (`App\Helpers\MenuCounts`, user 2026-12-17: "การแสดงจำนวน ที่ต้องเข้ามาดูเพื่อไม่ให้มีค้าง"):** a number behind ทรัพย์ / การจอง / แนบสลิป in the sidebar (+ แนบสลิป on the phone bar, a dot on "เมนู" for the other two, the sum on a folded group head), managers only, nothing when 0. One matter is counted in one menu only, and the page shows the same number: แนบสลิป = "ยังไม่แนบสลิป N" banner of `/properties` (same rule as `$slipNeeded` there: change both). **A late-fee bill with an approved late-fee invoice always counts** (user 2026-12-18: "ถ้ามีการสร้างใบแจ้งหนี้ค่าปรับ ต้องแสดงจำนวนในไซต์บาร์ด้วย และหน้าแรก ว่า ยังไม่แนบสลิปค่าปรับ"), also on a `deposit_confirmed` booking, a vacant property or when due (issue day + 7) falls next month (`HrPaymentRecord::slipUiState()` + `hasIssuedLateFeeInvoice()`); `MenuCounts::slip()['late_fees']` lists them for the dashboard card "ยังไม่แนบสลิปค่าปรับ N รายการ" (`dashboard/partials/late-fee-slips`, rows → `/properties/{id}?booking=`, > 5 → `/properties?filter=slip_late_fee`), the /properties banner says "ค่าปรับ N รายการ" and has a "ค่าปรับ" filter pill; การจอง = the red "ต้องจัดการ N" filter button of `/bookings` (`?todo=1`) = every `who = you` matter of NextSteps except bills already counted in แนบสลิป, + incomplete booking data; ทรัพย์ = "ข้อมูลทรัพย์ยังไม่ครบ" + "ว่างแต่ไม่ได้ประกาศ" (button only when there are any). Red = something past due, brown = look at it. Cached 5 min per manager; each list page recomputes and overwrites its own number, every slip attach/cancel calls `forgetSlip()` (do the same in a new action that changes a bill). CSS `.ag-count` in `layout.css` (its inner `span` has `top: -0.06px` on purpose: at 125% display scaling the baseline landed on a half pixel and the digits sat 1px low; measured headed at 90-250%, do not remove without re-measuring). Verified for all 10 managers on 2026-12-17: slip = the page rule, no `you` matter outside both menus.

**Slip alert popup (every page, managers only, user 2026-12-19: "ถ้าแอดมินเป็นคนแนบสลิป และอนุมัติแล้วหรือยังไม่อนุมัติ ให้แจ้งเตือน popup แบบเรียลไทม์ ... กดปุ่มรับทราบเพื่อปิด popup เท่านั้น ... แยกตามเบราว์เซอร์", then "ผู้เช่าแนบสลิปแล้ว ทำไมไม่แจ้งเตือน popup", then "แอดมินไม่ได้แนบนะ ผู้เช่าแนบ ปรับคำ title และต้องรองรับกรณีที่อนุมัติแล้วด้วย ต้องแสดงเตือนเพื่อทราบ"):** `layouts/partials/slip-alerts` (included at the end of `layouts/app`) polls `slip-alerts.index` (`SlipAlertController`, JSON, read only) every 15 s while the tab is visible and the user moved within 30 min (idle = no polling, so `AgentAuthMiddleware` presence is not kept alive all night; any input polls at once). Data = `App\Helpers\SlipAlerts::forManager()` (5 s cache), last 7 days, any booking of the manager's properties (`ManagedAssets::bookings()`, not `is_hidden`), two kinds: **upload** = a `payment_slip_batches` round by someone other than the manager (`BY_TYPES` = `customer` (web, or LINE: `via` `line` / `line_chat`), `agent`, `admin` (happyest "แนบสลิปแทนผู้เช่า" = approved at once, move/copy slips, utility slip link), `system` (slip auto-match); never `agent_manager`), id = record + round + upload time, per-round state = copy of happyest `PaymentController::lineSlipRounds()`; **approved** = the bill was approved whoever attached the slip (the manager's own slips included): `paid` = latest of `verified_at` (`verified_by` admin name, `verification_method` auto = ระบบตรวจสลิปอัตโนมัติ), `investor_verified_at`, last confirmed installment; `partially_paid` = last confirmed installment only (its `verified_at` can be a rejection time), id = record + approval time (revert + approve again = new alert). Uploader label = happyest `PaymentReviewContextService::uploaderLabel()` + the tenant's declared amount. The popup groups unacknowledged events per bill (admin attach + approve = one row; tenant upload still unacknowledged when approved = one row), max 30 rows + "และอีก N รายการ" (all acknowledged together), and the title says who did it: "ผู้เช่าแนบสลิปแล้ว" / "แอดมินแนบสลิปให้แล้ว" / "ตัวแทนแนบสลิปให้แล้ว" / "ระบบจับคู่สลิปให้แล้ว" / mixed "แนบสลิปเข้ามาใหม่" / "อนุมัติสลิปแล้ว" / "แนบสลิปใหม่ N · อนุมัติแล้ว M รายการ" (never "แอดมิน" when the tenant attached). A new upload on a bill already acknowledged gets "แนบใหม่ในบิลที่เคยแจ้งไปแล้ว"; the last 5 acknowledged ones show muted underneath. Closes only with "รับทราบ" (backdrop/Esc do nothing; its own Tab trap, id not ending `_backdrop` so the shared modal Esc/Tab handlers ignore it). Acknowledgements live in `localStorage` `agSlipAck:<agent_code>` of that browser only (computer and phone are separate; another tab of the same browser closes too via `storage`); waits while `/portfolio` is fullscreen. Tested 2026-12-19 on a sandbox DB copy at 1280 + 375: real tenant slip (R26A) = "ผู้เช่าแนบสลิปแล้ว", approving it after ack popped up "อนุมัติสลิปแล้ว" within 14 s, the manager's own approved slip + an admin attach-and-approve = 2 rows, the manager's own unapproved upload = nothing, backdrop/Esc keep it, a second browser still saw everything. One build = ~30-60 ms (a cold PHP process shows ~2.7 s on its first query: connection warm-up). **History page `/slip-alerts/history`** (user 2026-12-19: "เพิ่มปุ่มประวัติการแจ้งเตือนสลิปทั้งหมด เผื่อผู้บริหารโครงการ ดูย้อนหลัง ... เข้าใจง่ายโดยไม่ต้องมาถามแอดมิน"): bell button `ag-bell-btn` in the top bar (managers only, between the สัญญาใกล้หมด chip and the user button, label "ประวัติแจ้งเตือน" from 1280px, green when on the page), `SlipAlertController::history()` = the same events from `SlipAlerts::history($code, $days)` (`HISTORY_RANGES` 7/30/90/0 = ทั้งหมด, default 30, cache 30 s; all-time was ~850 events / 0.2 s for the busiest manager on 2026-12-19, slips start Jul 2026), hero counts for the range, collapsed "อ่านหน้านี้อย่างไร" (status meanings + how the popup works), search, tabs ทั้งหมด / มีคนแนบสลิป / อนุมัติแล้ว / รอทีมงานตรวจ / ไม่ผ่านการตรวจ (last two = uploads in that state now), grouped by day newest first, 40 a page; each row = who did what, property code chip + name, bill, tenant, details, the bill state now + what to do next, the rejection reason (`reason`, rejected rounds only) and "ดูบิล" → `/bookings/{id}#pay-{record}`. Read only. The popup footnote points to the bell.

**ค่าเช่าขึ้น 3% จากจองล่วงหน้า (user 2026-12-14: "ให้มองออกว่าราคามันอัพขึ้นเพราะ 2 เดือนก่อนหมดสัญญา"):** happyest rule (`Property::preLeaseRebookInfo()`, `BookingCreationService`): in the last 2 months before a tenancy ends, a booking made on the website or by an agent (old tenant or a new one; not admin) costs old rent x 1.03, deposit from the new rent, and stores `original_monthly_rent` + `previous_booking_id`. **A manager's renewal quote follows the same rule** (user 2026-12-14: "ไปหน้าใบเสนอราคามันไม่ขึ้นให้ ... ก็งงสิ"): issued when the old contract has 2 months or less left = old rent +3% (happyest `ManagerRenewalService::markupRate()`, saved as `pricing.renewal.markup_rate` / `new_rent`, deposit top-up = difference x 2, no processing fee, the reason on the form, quote page and PDF); earlier = old rent. Its booking stores `original_monthly_rent` without `previous_booking_id` (the old contract is in the quote's `pricing.renewal`). Admin renewals are unchanged (admin types the rent). `App\Helpers\RentIncrease` (`forBookings()`, `renewalPrice()` = copy of `markupRate()` + `preLeaseRebookOpening()`; constants = happyest `PRE_LEASE_REBOOK_*`) gives the old/new rent, % and one Thai sentence; the สัญญาใกล้หมด card shows "ต่อตอนนี้ X (+3%)" or "ต่อก่อน <date> ใช้ค่าเช่าเดิม" on rows not renewed yet, `/renewals` a rent box with the same answer; every place this app shows a contract's rent shows it: expiring card (this contract / the next one), `/renewals` (step 2, new-tenant block, old-contract card, rule line with the +3% price), `/properties/{id}` (rent tile + explanation + overlapping list), `/rental-rates`, dashboard recent customers. Display only, never in the counts. **`/property-info` shows the price the website shows** (user 2026-12-17: "ต้องแสดงราคาที่บวก 3% เหมือนหน้าเว็บ ผู้บริหารโครงการจะได้รู้ว่าราคาบวกแล้วเพราะไม่ไปรีบคุยกับผู้เช่าต่อสัญญาเอง"): `RentIncrease::webPrices()` = batch copy of happyest `Property::preLeaseRebookInfo()` + `isEligibleForPreLeaseRebook()` (= happyest `property-card` `$isPreLeaseRebookCard`); the old price is always next to the new one (user 2026-12-17: "ต้องแสดงราคาเดิมด้วย"): list rent cell + phone card = "<s>฿old</s> → ฿new", sky "+3% ยังไม่ต่อสัญญา", deposit of the new rent; detail hero tiles = new rent/deposit + "เดิม <s>X</s>" + a "(+3%)" jump link, price card row "ราคาที่แสดงบนเว็บ" = old → new for rent and deposit (replaces the markup row) while "ค่าเช่าต่อเดือน"/"เงินมัดจำ" stay admin's values. Verified identical to happyest for all 324 properties of the managers on 2026-12-17 (23 with +3%).

**Copied happyest pages (user, 2026-11-28: "บางอย่างต้องใช้ css ของผู้บริหารโครงการ ตอนนี้เหมือนคนละระบบ"):** copy the data, rules, sections and interactions of a happyest page, but render it in this app's design system: hero = the rounded **light** green card of /dashboard and /meters (class `ag-hero` from `layout.css` + `rounded-2xl`, `hero-shimmer-bar`/`hero-glow`/`hero-blob-*`; text via its variables: eyebrow `style="color: var(--ag-hero-muted)"`, sub `var(--ag-hero-text)`, `h2 text-xl lg:text-2xl font-black text-brand-950`, dividers `var(--ag-hero-line)`, chips `var(--ag-hero-glass)` + `var(--ag-hero-glass-border)`; primary action = `bg-brand-600 text-white rounded-xl` button, secondary = white glass. Since 2026-11-28 no dark green card with white text anywhere, login page included: user "สีเขียวแก่ไม่สวยไม่สบายตา") inside the normal `<main>` padding (no full-width band); page background = the app gray; font = `--font-sans`; colours = the Tailwind theme variables (`--color-brand-*`, `--color-gray-*`), no happyest emerald; cards `bg-white rounded-2xl border-gray-100 shadow-sm` with gradient icon squares; KPI tiles like the dashboard stat cards; tabs/filters = the gray segmented pills of /meters (count badge `bg-brand-600` / `bg-gray-400`); inputs like `x-form.input` (`rounded-xl border-gray-300 h-[42px]`); tables like the /meters table. The page CSS is unlayered, so it beats Tailwind utilities: never style plain elements (`h2`, `p`) that the hero builds with Tailwind classes (`.opf-page`'s heading default is scoped to `.opf-main`). Container breakpoints count the page padding (content is 32px narrower on phones, 48px on desktop than a full-width page: 1280px screen = 976px content). Check both against /meters and /dashboard at 375 + 1280.

---

## 3. Deployment Constraints & Anti-Patterns

> **CRITICAL - READ BEFORE SUGGESTING ANY CHANGE**
>
> This project is deployed manually via **FileZilla FTP/SFTP**. There is no CI/CD pipeline.
> Every change you suggest must be safe to upload as individual files without breaking the live system.

### 3.1 FileZilla-Safe Rules

**Static files are served only from `public/css/`, `public/build/`, `public/images/`** (+ favicon/robots): the root `.htaccess` maps just those folders (the app root is the project folder, not `public/`). A new `public/js/` or `public/fonts/` file 404s (2026-11-28). Put fonts under `public/css/fonts/` and ship page scripts inline from a Blade partial; do not change `.htaccess` on the server.

**Files safe to upload individually:**
- `app/Http/Controllers/*.php`
- `app/Models/*.php`
- `app/Helpers/*.php`
- `resources/views/**/*.blade.php`
- `routes/web.php`
- `public/css/` (compiled output only)
- `database/migrations/*.php` (upload first, then run `php artisan migrate` on server via SSH or admin panel)

**Files that require extreme caution:**
- `config/*.php` - changes here affect the entire application
- `app/Http/Middleware/*.php` - auth middleware change locks out all users if wrong
- `bootstrap/app.php` - application bootstrap, one error = total downtime

### 3.2 Absolute Prohibitions for Production

**NEVER suggest or do any of the following for production:**

1. **`composer require <package>`** - Adding packages requires uploading the entire `vendor/` folder (hundreds of MB). Instead, use only existing packages already in `composer.json`.

2. **`npm install` or `npm ci` on production** - Node.js and npm are not available on most shared hosting. Build assets locally (`npm run build`) and upload only the compiled `public/css/` directory.

3. **Restructuring directories** - Never move, rename, or delete existing directories (`app/`, `public/`, `resources/`, `routes/`, `storage/`, `bootstrap/`). FileZilla cannot detect deletions on the server.

4. **Changing `.env` content via code** - Never hardcode production credentials. Never suggest editing `.env` on the server through any automated means. Production `.env` is managed manually on the server and must never be overwritten by uploads.

5. **Uploading `vendor/`** - Never suggest uploading `vendor/` directory. It's over 100MB and must be managed via SSH + `composer install` directly on server if ever needed.

6. **Uploading `node_modules/`** - Never upload this directory. It has no place on the production server.

7. **Uploading `.env`** - The local `.env` must never be uploaded. The production server has its own `.env` with real database credentials, app keys, and production URLs.

8. **Uploading `storage/`** - The `storage/` directory contains runtime data (logs, sessions, cache). Overwriting it will wipe active sessions and logs.

### 3.3 Config Separation (Local vs Production)

| Config | Local (`.env`) | Production (`.env` on server) |
|---|---|---|
| `APP_ENV` | `local` | `production` |
| `APP_DEBUG` | `true` | `false` |
| `DB_CONNECTION` | `sqlite` | `mysql` |
| `APP_URL` | `http://localhost/agent/public` | `https://yourdomain.com` |
| `LOG_LEVEL` | `debug` | `error` |

When writing code, never hardcode values that differ between environments. Always use `config('app.name')`, `env('APP_URL')`, or the appropriate config helper.

### 3.4 Migration Safety

Database changes are migration files only - never write a `.sql` file (user, 2026-10-26: "ฉันสะดวก migrations กด migrations เอง"). The user uploads the migration and runs it from production's `/deploy` page ("Migration", `DeployController::runMigrations()`). Before writing a migration:

- **Idempotent:** `Schema::hasTable` / `hasColumn` checks before creating, guarded data changes - the same DB is shared with Happy Realestate, whose migrations may have made the structure already.

- **Additive only:** Add columns or tables. Never drop columns or tables in migrations used on an active production system without explicit user approval.
- **Nullable new columns:** Any new column added to an existing table must be `nullable()` or have a `default()` value, so existing rows are not broken.
- **Test locally first:** Always verify `php artisan migrate` runs clean locally before uploading.

---

## 4. Strict Don'ts (AI Behavior Rules)

These rules prevent the AI from inventing changes outside the project's scope:

1. **Do not install new Laravel packages** without explicit user request listing the exact package name
2. **Do not refactor working code** while fixing a bug - fix only the reported issue
3. **Do not add unnecessary abstraction** (interfaces, contracts, repositories, service providers) unless the user specifically asks
4. **Do not create API endpoints** - this application has no API consumers
5. **Do not introduce JavaScript frameworks** (Vue, React, Alpine.js) - Blade + Tailwind only
6. **Do not rename existing route names** - route names are referenced throughout blade files; renaming breaks the app
7. **Do not change the `ag_logs` table structure** without running a new migration - never alter the Model to map to a different column name without a matching migration
8. **Do not add new middleware** without registering it in `bootstrap/app.php`
9. **Do not generate seeders for production data** - seeders are for local development only
10. **Do not change `vite.config.js`** without also updating any affected blade `@vite()` directives
11. **Do not place absolute-positioned icons inside `<input>` fields** - adding a left icon requires `pl-10`+ on the input AND the icon must be absolutely positioned; mismatched values cause the icon to overlap the placeholder/typed text. If you need an icon next to an input, place it outside the input in a flex row, or omit it entirely. The password-toggle eye button on the right (`pr-11`) is the only accepted exception because it does not overlap text.

---

## 5. When Adding a New Feature (Checklist)

Before writing any new feature code, verify:

- [ ] Does a Blade component already exist for the UI element needed? Use it.
- [ ] Is the route protected with `->middleware('auth.agent')`?
- [ ] Does every state-changing action call `LogHelper::logSystem()`?
- [ ] Are new DB columns nullable or have defaults (migration safety)?
- [ ] Does the compiled CSS (`npm run build`) need to be re-uploaded?
- [ ] Is any new config value in `.env.example` and NOT hardcoded?
- [ ] Does the change require uploading only individual PHP/Blade files (FileZilla safe)?
