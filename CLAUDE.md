# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

vec.tap is a timetabling system for Thai vocational colleges (ปวช./ปวส.). It is plain PHP 8 with no framework, no Composer, no build step and no test suite. The UI text, flash messages and exception messages are in Thai, so keep new user-facing strings in Thai.

`README.md` is a leftover handoff note from a Claude Design export. Its file paths (`untitled/project/...`) do not exist. The original HTML prototype is `project/ระบบจัดตารางเรียนอาชีวศึกษา.dc.html`, with `project/support.js` beside it. Use it only as a visual reference. The real app is under `app/`, `views/` and `assets/`.

## Running it

- **Local (Windows, XAMPP):** Apache serves the repo at `http://localhost/vec.tap/`. The root `.htaccess` sends every request to `index.php` and blocks `app/`, `config/`, `database/`, `scripts/` and `storage/`. `base_path()`/`url()` in `app/helpers.php` handle the subfolder prefix, so always build links with `url('/path')`.
- **First run:** if `storage/installed.lock` is missing, every request redirects to `install.php`. The installer writes `config/config.php` (DB settings and the `app_key` used by `Crypto` to encrypt AI keys), runs migrations, can seed 3 sample schools (`database/seed.php`), and creates the superadmin. `config/config.php` and the lock file are gitignored.
- **Linux sandbox:** `scripts/install.sh` copies the helpers to `/opt/vec-tap`. `scripts/start.sh` starts MariaDB, then runs `scripts/provision.php`, which creates the DB and user, migrates, seeds, and writes the config. Credentials go in `/opt/vec-tap/secrets.env`. `scripts/router.php` is the router for `php -S` and copies the `.htaccess` rules.
- **Syntax check (the only check there is):** `C:/xampp/php/php.exe -l app/Http.php`. Check every PHP file you touch.
- `app/bootstrap.php` sets the timezone to `Asia/Bangkok`, overriding XAMPP's `php.ini` (`Europe/Berlin`), so PHP's `date()` matches MariaDB's `NOW()`.
- The database must be MariaDB 10+. `Database::assertMariaDb` refuses MySQL. Migrations use window functions and MariaDB SQL.

## Architecture

**Request flow:** `index.php` → `app/bootstrap.php` (requires every class, starts the session, sets security headers and a global exception handler that returns JSON or HTML) → `dispatch()` in `app/Http.php`. Routing is one long `if ($path === ... && $method === ...)` chain. Each route calls a `page_*()` function in the same file. Every POST runs `Csrf::check()` first. Add a route by adding a branch there and a `page_*` function.

**POST handlers are action multiplexers.** A page such as `/schedule`, `/data` or `/rms` has one POST handler that reads `post_string('action')`. Some actions pack their arguments with colons, for example `move:entryId:day:start:len`, split by `explode(':')`. Each handler ends with `flash(...)` and `redirect(...)`. When `wants_json()` is true, it returns JSON instead.

**AJAX convention:** the view scripts (`views/schedule.php`, `views/data.php`, `views/rms.php`, `assets/js/app.js`) send forms with `fetch(form.action, { headers: { Accept: "application/json" } })`. `wants_json()` only looks at the `Accept` header. A fetch without it gets an HTML redirect or error page back. Recent commits fixed exactly this bug. The schedule board sends back re-rendered HTML from `views/partials/schedule_board.php` (`schedule_board_json`).

**Views:** `render('name', $data)` extracts `$data` into `views/name.php`, then wraps the output in `views/layouts/app.php`. `layout: 'blank'` skips the wrapper, which `print.php` uses. `app_shell()` in `app/Ui.php` builds the sidebar navigation. Escape output with `e()`. Pages must work on phones and tablets: at 980px and below the sidebar becomes a slide-in menu (`data-nav-toggle` in `assets/js/app.js`), and the responsive rules for 980px and 640px sit at the end of `assets/css/app.css`. Wide tables and the timetable scroll inside their own box, never the whole page.

**Multi-tenancy:** almost every table has a `school_id`. `SchoolContext::id()` gives the current school. For a superadmin it is the school picked in the session, switched through `POST /school`. For everyone else it is the user's own `school_id`. Every `Repo` query takes `$schoolId` and filters on it. Keep this for new queries.

**Login.** A superadmin picks the mode on `/sync`, stored as `config['login_mode']`: `sso_password` (default) or `sso_only`. `sso_only` can be chosen only when `Auth::ssoReady()` is true (secret set and at least one finished sync). `Auth::loginMode()` falls back to `sso_password` whenever SSO stops being ready. In `sso_only`, password login (`Auth::attempt`) accepts only `superadmin`, and `/login/admin` is the emergency password page for a superadmin. `GET /auth/login` stores a random `state` (in the session and in the `vec_sso_state` cookie with SameSite=None, because the callback is a cross-site POST that does not carry the Lax session cookie) and redirects to RVC-ONE. `/auth/callback` is exempt from `Csrf::check()`. It checks `state`, then verifies `token_id`/`token_key` server-side with `RvcOne::verifyToken()` before `Auth::loginFromRvcOne()` creates the session. That function links by `users.oa_user_id`, then by email, then by matching a teacher. It creates a teacher account on first sign-in and refuses students. `users.is_active = 0` (set when RVC-ONE reports `suspended`) blocks login and existing sessions. User accounts are managed on `/users` (`app/UserAdmin.php`). A superadmin can grant any role, including superadmin. A `school_admin` manages only their own school and can grant up to `school_admin`. Nobody can change their own role or deactivate their own account. Admins can create an account ahead of time for a synced person who has not signed in yet, and that person's first SSO sign-in picks it up with the assigned role.

**Roles:** `superadmin`, `school_admin`, `scheduler`, `teacher`. The checks are `Auth::requireUser()` and `Auth::requireRole([...])`. Timetable permissions live in `ScheduleActions`. Admins and schedulers can edit any group. A teacher can edit only the groups assigned to them as group scheduler (migration 011, `Repo::schedulerGroupIds`).

**Key classes (all `final` with static methods):**
- `Repo`: almost all SQL, using PDO prepared statements through `Database::pdo()`.
- `ScheduleEngine`: pure timetable logic with no DB access. It covers placement checks, auto-run, lunch locking by level, period limits (`LAST_PERIOD` = 12, with each school setting its own `max_period`), twin groups (กลุ่มคู่) and teacher-hour caps. It also has `present()`, which builds the board grid. `Http.php` loads the data, calls the engine, then saves the result.
- `RvcOne` and `UserSync`: the only link to the college's systems. The direct RMS import was removed. `RvcOne::settings()` holds the endpoint, `client_id`, `redirect_uri` and target `school_id` as defaults, which `config['oa']` can override. A superadmin picks the target school on `/sync`, which saves it to `config['oa']['school_id']`. The secret comes only from `config['oa']['client_secret']` (a superadmin sets it with the form on `/sync`, which writes it through `config_save()`) or env `OA_CLIENT_SECRET`. It must never be committed, logged or echoed back. `UserSync::run()` pages through the User-sync API and upserts staff into `teachers` and students into `students` by `oa_user_id`. The first time, it matches existing teachers by national ID (`rms_people_id`) or by name with title prefixes removed (`normalizeName`). `since` moves only after every page has arrived. It keeps every person field the API sends (department, position, duties, email, Google email, username, phones, birthdate) in `oa_*` columns, and RVC-ONE's department overwrites `teachers.dept`. Optional fields are written only when the payload contains them, because RVC-ONE sends only the fields an admin has granted to this app. Raise `UserSync::DATA_VERSION` when you start storing a new field: the next run then does one full sync to fill old rows. Run it from `/sync` or `scripts/user-sync.php [--full]` (cron). Tests can pass a fake fetcher to `run()`.
- The `rms_*` columns (`rms_group_code`, `rms_key`, `rms_people_id`) and `rms_*` tables remain as data from the old RMS imports. They are still used as group/plan keys, and `rms_people_id` holds the national ID.
- `Assistant` and `AiClient`: the chat assistant. It tries local intent handling first, then calls an OpenAI-compatible or Google API. Provider presets are in `Defaults.php` (`ai_catalog()`). API keys are stored encrypted with `Crypto` (`app_key`).
- `Spreadsheet`: CSV/XLSX import and export for the `/data` tabs and templates.
- `Skills`: matches teacher skills to subjects and works out teaching loads.

**Migrations:** `database/migrations/NNN_name.php` returns `['name' => '<Thai description>', 'statements' => [sql, ...]]`. `Migrator` runs pending files in filename order and records each one's sha256 checksum in `schema_migrations`. A superadmin can also run them from `/migrations`. Never edit a migration that has already been applied, because that causes a checksum mismatch. Add the next numbered file instead. Data-fixing migrations are normal here (see 012, 017).

## Baseline requirements (the user's standing brief for their PHP web apps)

- PHP 8.2+ and MariaDB 10+. `install.php` currently checks only for `PHP_VERSION_ID >= 80000`.
- `install.php` must be safe to run more than once. It checks the required PHP extensions and that folders can be written, and it finishes with a form for the admin username and password.
- Admins get a migrations menu for managing schema changes (`/migrations`, superadmin only).
- **Self-update** (`/update`, superadmin only, `app/SelfUpdate.php`): runs `git fetch` + `reset --hard @{u}` through `proc_open` with a fixed argv (no shell), then `opcache_reset()` and pending migrations. History goes to `storage/logs/self-update.log` as JSON lines. It can be turned off with `'self_update' => false` in `config/config.php`, and `'git_binary'` sets the git path when Apache's PATH lacks git. Anything that must survive an update has to be gitignored.

## Repository rules (from `.cursor/rules/`)

- **Commit and push when the work is done.** Once a requested change is finished and checked, commit the relevant files and push the current branch without being asked. The commit message is one or two sentences on why the change exists, matching `git log`. Don't force-push, don't skip hooks, don't make empty commits, and don't commit secrets or scratch scripts. Stop if the user says not to commit or not to push.
- **Request queue.** A new user message does not replace unfinished requests. Work oldest first, and don't start a newer task while an older one is unfinished, unless the user says to. End every reply with the queue of waiting requests, oldest first, or say that nothing is queued.
