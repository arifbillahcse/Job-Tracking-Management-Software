# Job Tracker

**Moving & Storage Management System for BH Relocation / American Pro Van Line**

Built by **Softorio** (Web & Custom Software Development) · Support: **support@softorio.com**

Job Tracker is a custom web application. It runs the whole moving and storage operation in one place: jobs, carriers, drivers, foremen, trip sheets, storage fees, carrier invoices and payments. It was built around the company's own spreadsheets and way of working, and was changed many times based on the client's direct feedback.

| | |
|---|---|
| **Live address** | app.americanprovanline.com |
| **Current version** | see the `VERSION` file (also shown in the footer of every page) |
| **Built with** | Core PHP 8.1+, MySQL / MariaDB, Bootstrap 5.3, HTML, CSS, JavaScript (no PHP framework, no external services) |
| **Hosting** | Runs on standard cPanel / Apache hosting, or Nginx |
| **Changes, version by version** | `CHANGELOG.md` (also inside the app for administrators: user menu, **What's new**) |

---

## Contents

1. [The software at a glance](#1-the-software-at-a-glance)
2. [What the software does](#2-what-the-software-does)
3. [How a job moves through the company](#3-how-a-job-moves-through-the-company)
4. [Money rules and formulas](#4-money-rules-and-formulas)
5. [Users, roles and permissions](#5-users-roles-and-permissions)
6. [Folder tree](#6-folder-tree)
7. [Installing on a new server](#7-installing-on-a-new-server)
8. [Upgrading to a new version](#8-upgrading-to-a-new-version)
9. [Daily operation, backups and health checks](#9-daily-operation-backups-and-health-checks)
10. [Command-line tools](#10-command-line-tools)
11. [Security](#11-security)
12. [Quality and testing](#12-quality-and-testing)
13. [Documentation index](#13-documentation-index)
14. [Support and ownership](#14-support-and-ownership)

---

## 1. The software at a glance

| | |
|---|---|
| Versions released | over 100, each one tested before release (see `CHANGELOG.md`) |
| Database updates (migrations) | 44, numbered, run in order; **none of them deletes data** |
| Data tables | 25 |
| Pages and actions | 135 (every one has an access rule) |
| Code | about 24,000 lines |
| Automated checks | over 3,500 unit and integration checks, plus HTTP and browser tests, run before every release |

**Design rules followed throughout:**

* **Nothing is lost by mistake.** Jobs go to a Trash and can be restored. Database updates only add or copy data, never remove it. Every change is written to an audit log.
* **The server checks everything.** Each rule (who may do what, required fields, money formulas) is enforced on the server, not only on the screen.
* **Built for the client's process.** Screens, columns and formulas follow the company's own sheets (job board, trip closing sheet, carrier invoice).

---

## 2. What the software does

### Jobs & workflow
* Full job record: Job #, customer name and phone (tap-to-call), from / to, job location, pickup date and time, 1st available date (or TBA), A-CF / E-CF, **reference**, job lot, color, range, pads, **broker (required)**, notes, and four checks (Confirmed, E-Signed, Job Docs, Bill of Lading).
* **Job # is unique.** A duplicate is refused, even against a job in the Trash.
* **Sections (tabs):** All Jobs, Booked, Future Jobs, Ready for Delivery, More Than 30 Days, **Jobs in Storage** (picked up, not on a truck yet), Stage, In Transit, Delivered, plus a monthly **pickup Calendar**.
* **One search box** finds jobs by job #, reference, customer, phone (in any format: `555-123-4567`, `(555) 123 4567` and `5551234567` all match), foreman, carrier, driver, job lot, broker or trip. More filters: status, dates, from / to, carrier, driver, broker, foreman, overdue.
* **Add New Job** is in the sidebar, under All Jobs.
* **Customer payments:** record each partial payment with its date and note. The **Balance Due goes down automatically**, and every payment is listed on the job.
* **Trash and restore:** a deleted job keeps its data and its Job # stays reserved. **Deleted Jobs** in the sidebar lists them, each with a **Restore** button.
* **Optimistic locking:** if two people edit the same job at the same time, the second save is stopped instead of silently overwriting the first.

### Storage
* **Automatic monthly storage fee:** CF × rate, once a job has waited more than a set number of days (default: $0.60 per CF per month after 30 days, counted from the pickup date). Rate, days, basis and mode are adjustable in **Storage Fee** settings.
* Manual override of the fee on a job, and **month-by-month storage payments**.
* Fees are re-assessed every day automatically while a job is open, and **stop at delivery**: a delivered job keeps the fee it had on its delivery date.

### Carriers, drivers & foremen
* **Carriers** page with phone, address, US DOT and MC number. The Carrier box on jobs offers this list (a new name typed on a job is added to it).
* **Drivers** page with phone and license. A driver typed on a job is saved for next time, and its phone fills in automatically.
* **Foremen** page; each foreman has trips.
* **A job in Stage or In Transit must have a carrier and a driver** (the driver phone stays optional).

### Trips (foreman trip sheets)
* A trip has a trip #, a foreman, begin / end dates, mileage (start / end) and daily **entries** (Pickup / Delivery / Other), sorted by date.
* **Expenses per entry:** Diesel, Gallon (3 decimals), Hotels, Helpers, MISC, Commission, Extra.
* **Collections:** BH Collected, Foreman Collected, Zelle.
* **Totals:** closing-sheet totals, total mileage and **miles per gallon**.
* **The same job on several days** (a pickup that takes a couple of days) can be entered once per day; its **Total to BH counts only once** per trip, on its first day.
* **Per entry, in an Actions column at the right end of the row:** **Remove** takes one entry off the trip (the job and the trip are not deleted), and **Move** moves the job to another trip or foreman.
* **A trip that still has jobs cannot be deleted.**
* **Report by foreman** and **CSV export**. Column headers stay frozen while scrolling.
* Changing a job's number, customer, from / to, or a trip's foreman updates the trip entries automatically.

### Carrier invoices (Invoice / Carrier)
* Numbered invoices **DI-1, DI-2, …**; numbers are never reused.
* **Type a Job # and the line fills from the job** (customer, route, carrier, Balance Due). CF is typed by hand.
* **New invoice** and **Add to existing invoice** right from the job page.
* **Saving a carrier invoice fills in its jobs:** a job with no Carrier or Driver yet gets the invoice's, so **Move to Stage** opens with them filled in. A carrier or driver already on a job is never changed; correcting the invoice later corrects what it filled in.
* **Safety rules:** a job can be on only one invoice, and a job is billed only to its own carrier. A job's carrier cannot change while it is on an open invoice.
* **Open invoices follow the job:** when a job's balance changes, its Bal. Due on open invoices follows.
* **Payments:** record full or partial payments; the balance left is shown, and the invoice is marked **Paid** automatically when fully paid.
* **Print / Save as PDF** with the company logo, **Void** with a reason (a voided invoice is kept, never deleted), and **CSV / ZIP export**.
* **Carrier Statement:** all jobs of one carrier with totals, printable with a signature line.

### Notice Board
* **Company notices on the Dashboard** (for example "Warehouse closed on Friday"), with a priority: **Info**, **Important** or **Urgent**, an optional **Show until** date and **Pin to the top**.
* An **Urgent** notice is also a red banner at the top of every page until each person presses **Got it**.
* Admin and Manager post, edit, archive and restore notices (**Administration -> Notices**); everyone reads them. Archived notices are kept, and every change is in the audit log.

### Data, security & administration
* **Import** jobs from Excel / CSV, with a preview before anything is saved; **export** any job list to CSV or Excel. The old application's data (companies, drivers, invoices) was imported.
* **Users, roles and permissions:** Admin, Manager and Staff, plus a permission matrix to fine-tune each role. Staff can be blocked from seeing money.
* **Secure sign-in** with lockout after repeated failed attempts, optional "keep me signed in", and forced password change.
* **Audit log** of who changed what and when (sign-ins, every job change, settings, invoices, trips).
* **Dashboard** with counts per section, upcoming jobs and money totals.
* **Settings:** company name, logo and address (used on invoices), storage fee rules, carrier list, and other options.
* **Backup, health-check and verify tools** (see sections 9 and 10).
* **What's new:** a page for administrators listing every change. It is temporary and switches itself off after the date set in Settings.

---

## 3. How a job moves through the company

<p align="center">
  <img src="docs/images/job-workflow.svg" alt="Job status workflow: Booked, Stage, In Transit, Delivered, with On Hold and Cancelled" width="100%">
</p>

```mermaid
flowchart LR
    B[Booked] -->|Move to Stage<br/>carrier + driver| S[Stage]
    B -->|Move to In Transit<br/>carrier + driver| T[In Transit]
    S -->|Move to In Transit| T
    S -->|Back to Booked| B
    T -->|Mark as Delivered| D[Delivered]
    D -->|Reopen| T
    B -->|Put on hold| H[On Hold]
    S -->|Put on hold| H
    T -->|Put on hold| H
    H -->|Resume| B
    B -->|Cancel| C[Cancelled]
    S -->|Cancel| C
    T -->|Cancel| C
    H -->|Cancel| C
    C -->|Reopen as booked| B
```

* **Booked → Stage / In Transit:** a dialog asks for the **carrier and the driver** (both required) and the driver phone (optional).
* **Moving to In Transit** saves today's date as the **loaded date**. **Mark as Delivered** saves today as the **delivery date**. Both can be corrected later on Edit.
* **Put on hold, Cancel and Reopen** require a reason. Every status change is saved with its history (who, when, note) and shown on the job page.
* Which buttons a user sees depends on their permissions (for example, only some roles may reopen a delivered job).

---

## 4. Money rules and formulas

The server calculates these; they cannot be typed over by mistake.

| Where | Formula |
|---|---|
| Job, Total to BH | **Total to BH = Grand Total − Deposit** |
| Job, Balance Due | **Balance Due = Total to BH − Paid − Discount − Paid at Delivery** |
| Job, Paid (with recorded payments) | **Paid = the sum of the recorded customer payments** (the field is then locked on the form) |
| Storage fee (monthly mode) | **CF × rate × months stayed**, after the set number of days (default 0.60 × CF per month after 30 days) |
| Carrier invoice, line fee | **Fee = CF × Rate** (rate up to 4 decimals) |
| Carrier invoice, total | **Total Due = Subtotal − CF Pay − Labor − Pads + Paid** |
| Carrier invoice, status | **Paid** automatically when the recorded payments cover the total |
| Trip, mileage | **Total mileage = Mile end − Mile start** |
| Trip, fuel | **Miles per gallon = Total mileage ÷ Total gallons** |
| Trip, expenses | **Total expenses = Diesel + Hotels + Helpers + MISC + Commission + Extra** |

Users without the "see money" permission never receive these figures from the server: they are left out of the page and of exports, not only hidden.

---

## 5. Users, roles and permissions

Three roles come ready; an administrator can change what each role may do in **Roles & Permissions** (the code checks permissions, never role names).

| Role | In short |
|---|---|
| **Admin** | Everything, including users, roles, settings and the audit log. |
| **Manager** | Runs day-to-day operations: jobs, statuses, money, imports and exports, trips, invoices, carriers, drivers, storage fee rate. |
| **Staff** | Enters and updates jobs. By default no money figures, no deleting and no imports. |

Permissions include: view / create / edit / delete jobs, change status, reopen, see money, edit money, import, export, trips (view, manage, expenses, export), foremen, invoices (view, manage), carriers, drivers, users, roles, audit log, settings, storage fee. The full matrix is in `docs/permission-matrix.md`.

Safety rules: a user can only grant permissions they hold themselves, the last administrator can never be removed, and permission changes take effect on the next page load (no sign-out needed).

---

## 6. Folder tree

```text
Job-Tracking-Management-Software/
├── .htaccess                     refuses web access to everything outside public/ (safety net for shared hosting)
├── .env.example                  settings template: database, site address, session times (copy to .env)
├── .gitignore                    keeps .env, logs, backups, uploads and sessions out of git
├── VERSION                       the installed version number (shown in the footer)
├── CHANGELOG.md                  every version: what changed and how to upgrade
├── README.md                     this file
├── composer.json                 project description and PHP requirements (no external packages needed)
│
├── public/                       THE ONLY FOLDER THE WEB SERVER SHOULD SERVE (document root)
│   ├── index.php                 single entry point: every page goes through it
│   ├── .htaccess                 Apache rewrite rules (all requests → index.php)
│   └── assets/
│       ├── css/app.css           the application's styles
│       ├── js/app.js             the application's scripts (no inline scripts: strict security policy)
│       ├── fonts/                Inter font files (served locally)
│       ├── img/                  reserved for static images (the uploaded logo is kept in storage/branding/)
│       └── vendor/bootstrap/     Bootstrap 5.3, served locally (no CDN in production)
│
├── app/                          the application code (never web-accessible)
│   ├── bootstrap.php             loads settings, the autoloader and the error handler
│   ├── Config/
│   │   ├── app.php               general settings (name, timezone, sessions)
│   │   ├── routes.php            every page / action, with its permission
│   │   ├── permissions.php       all permissions and the default roles
│   │   ├── statuses.php          job statuses and the allowed moves between them
│   │   ├── navigation.php        the sidebar menu
│   │   └── settings.php          default values of the Settings page
│   ├── Core/                     the small framework: router, request / response, session, CSRF, validator,
│   │                             database (PDO), authentication, views, logger, error pages, clock
│   ├── Middleware/               checks run before a page: signed in, permission, CSRF, security headers
│   ├── Controllers/              one per area: Jobs, Job lists, Calendar, Trips, Foremen, Invoices, Carriers,
│   │                             Drivers, Customers, Import, Export, Users, Roles, Settings, Audit, Account, Dashboard, Notices
│   ├── Services/                 the business rules, for example:
│   │   ├── JobService.php            job create / edit and the money formulas
│   │   ├── JobWorkflowService.php    status moves (Stage, In Transit, Delivered, hold, cancel, reopen)
│   │   ├── JobPaymentService.php     customer payment records
│   │   ├── StorageFeeService.php     automatic storage fees
│   │   ├── TripService.php           trip sheets, entries, remove / move, totals
│   │   ├── InvoiceService.php        carrier invoices, lines, Bal. Due, void
│   │   ├── InvoicePaymentService.php invoice payments and Paid status
│   │   ├── CarrierStatement.php      the carrier statement
│   │   ├── ImportService.php         CSV / Excel import with preview
│   │   ├── ExportService.php         CSV / Excel export
│   │   ├── AuditService.php          the audit log
│   │   ├── BackupService.php         database backups
│   │   ├── DeployCheck.php           the checks behind cli/verify.php
│   │   ├── Import/                   field list, CSV / Excel readers and writer
│   │   └── OldData/                  importer for the old application's data
│   ├── Repositories/             database queries for jobs, trips, users, roles, audit log, settings
│   ├── Validation/               form rules for jobs and trips
│   ├── Database/                 migration runner and seeder
│   └── Helpers/                  small helper functions (formatting, pagination, password policy)
│
├── views/                        page templates (HTML), one folder per area
│   ├── layouts/                  page frame (sidebar, top bar, footer)
│   ├── partials/                 shared pieces (sidebar, flash messages, empty states)
│   ├── dashboard/  jobs/  trips/  foremen/  invoices/  carriers/  drivers/  customers/
│   ├── import/  users/  roles/  audit/  settings/  account/  auth/
│   └── errors/                   403 / 404 / 500 pages
│
├── database/
│   └── migrations/               001 … 044, numbered SQL files, run once each, in order
│
├── cli/                          command-line tools (see section 10)
│
├── storage/                      private data written by the app (never web-accessible, not in git)
│   ├── backups/                  database backups
│   ├── branding/                 the uploaded company logo
│   ├── exports/  imports/        temporary export and import files
│   ├── logs/                     application and cron logs
│   └── sessions/                 sign-in sessions
│
├── deploy/                       server configuration examples
│   ├── apache-vhost.conf.example
│   ├── nginx.conf.example
│   ├── php-overrides.ini         recommended PHP settings
│   ├── cron.example              the daily scheduled tasks
│   └── env.production.example    production .env template
│
├── docs/                         full documentation (see section 13)
├── scripts/
│   └── build-release.sh          builds a clean release archive (without tests and git files)
└── tests/                        automated tests (see section 12)
```

---

## 7. Installing on a new server

**Requirements:** PHP **8.1 or newer** with the `pdo_mysql`, `mbstring`, `fileinfo` and `zip` extensions; **MySQL 5.7+ / MariaDB 10.3+**; Apache (with `mod_rewrite`) or Nginx; HTTPS.

```bash
# 1. Get the code
git clone https://github.com/arifbillahcse/Job-Tracking-Management-Software.git job-tracker
cd job-tracker

# 2. Settings: database, site address
cp .env.example .env          # then edit: APP_URL, DB_HOST, DB_DATABASE, DB_USERNAME, DB_PASSWORD

# 3. Database and first administrator
php cli/migrate.php           # creates all tables
php cli/seed.php              # permissions, the Admin / Manager / Staff roles, default settings
php cli/create-admin.php --username=owner --name="Your Name" --force-change
                              # prints a one-time password; a new one is asked at first sign-in

# 4. Check
php cli/doctor.php            # environment self-check (PHP version, extensions, folders, settings)
php cli/verify.php            # read-only check of every list, invoice and export query on the real database
```

5. Point the web server's **document root to the `public/` folder** (on cPanel: the domain's document root). Nothing outside `public/` must be reachable from the web; the root `.htaccess` is a second safety net.
6. Install the **daily tasks** from `deploy/cron.example` (backup, cleanup, storage fees, weekly self-check).
7. Sign in, upload the company logo and check the storage fee rules in **Settings**.

Step-by-step guides for cPanel, Apache and Nginx are in `docs/deployment.md`.

---

## 8. Upgrading to a new version

Every release lists its own upgrade steps in `CHANGELOG.md`. The usual steps, run in the application folder on the server:

```bash
php cli/backup.php            # 1. back up the database first
git pull origin main          # 2. get the new version
php cli/migrate.php           # 3. apply new database updates (only the new ones run; none deletes data)
php cli/verify.php            # 4. check that everything works on the real database
```

Then reload the browser with **Ctrl+F5**. The footer shows the new **version and build**.

---

## 9. Daily operation, backups and health checks

| When | Task | Command |
|---|---|---|
| Every day 00:20 | Storage fees follow the calendar (the app also does this on the first page view of the day) | `php cli/storage-fees.php` |
| Every day 02:15 | Database backup, keeping the newest 14 | `php cli/backup.php --keep=14` |
| Every day 03:10 | Housekeeping: old sign-in attempts, abandoned import previews, old logs | `php cli/cleanup.php --apply` |
| Every Monday 07:00 | Self-check; problems show up in the log / cron mail | `php cli/doctor.php` |

* Backups are written to `storage/backups/`. **Copy them off the server regularly** (see `docs/operations.md`).
* Logs are in `storage/logs/`. Errors are logged, never shown to users in production.

---

## 10. Command-line tools

| Command | What it does |
|---|---|
| `php cli/migrate.php [--status]` | Applies new database updates, or lists which are applied |
| `php cli/seed.php` | Creates / syncs permissions, roles and default settings |
| `php cli/create-admin.php` | Creates an administrator (prints a one-time password) |
| `php cli/create-user.php` | Creates a user with a role |
| `php cli/reset-password.php --username=…` | Break-glass: a new temporary password for a user |
| `php cli/sync-roles.php [--apply]` | Gives Manager / Staff new default permissions added in later versions (only adds) |
| `php cli/backup.php [--keep=14]` | Database backup into `storage/backups/` |
| `php cli/cleanup.php [--apply]` | Housekeeping (dry run unless `--apply`) |
| `php cli/storage-fees.php` | Re-assesses automatic storage fees |
| `php cli/fill-carriers.php [--apply]` | One-time catch-up (v1.84.0): fills the empty Carrier / Driver of jobs on a carrier invoice made before the job; without `--apply` it only lists them |
| `php cli/doctor.php` | Environment self-check (exit code 1 on a problem) |
| `php cli/verify.php` | Read-only check of the real database: every list, statement, invoice and export query |
| `php cli/route-audit.php` | Proves every page has one access rule and nothing changes data over a plain link |
| `php cli/permission-report.php` | Prints who can do what |
| `php cli/import-old.php` | Imports the old application's companies, drivers and invoices (dry run unless `--apply`) |
| `php cli/seed-demo.php` | Demo data for a test installation (never on the live site) |
| `php cli/fetch-assets.php` | Downloads Bootstrap into `public/assets/vendor/` (needed once) |

---

## 11. Security

* **Passwords** hashed with Argon2id; strong password policy; one-time temporary passwords stored only as hashes.
* **Sign-in protection:** lockout after repeated failed attempts (per account and per IP), with the same message for every failure, so nobody can find out which usernames exist.
* **Sessions:** secure cookies (HttpOnly, SameSite), new session id at sign-in, idle and absolute time-outs; changing a password signs out the other sessions.
* **Every form** is protected against cross-site request forgery (CSRF token plus Origin check).
* **Database:** prepared statements only; sorting and filters are whitelisted; search text is escaped.
* **Deny by default:** every page must declare who may open it; `cli/route-audit.php` proves it.
* **Strict Content-Security-Policy** and security headers; no inline scripts; Bootstrap and fonts served locally.
* **Money is removed on the server** for users without the money permission (pages and exports).
* **Audit log** of sign-ins, lockouts, password changes, denied access and every change to jobs, trips, invoices and settings.
* **Private folders:** only `public/` is served; `.env`, code, logs, backups and uploads are never reachable from the web.

Details: `docs/security-review.md`.

---

## 12. Quality and testing

Every release is tested before it is published:

| Suite | What it covers |
|---|---|
| `php tests/run.php` | Over 3,500 unit and integration checks (rules, formulas, permissions, every page) on a throw-away database |
| `tests/smoke-*.sh` | End-to-end checks over real HTTP: sign-in and security, jobs, workflow, import / export, settings and audit, users and roles |
| `tests/e2e/uat.js` | A browser walkthrough of the client's daily workflow (Playwright) |
| `tests/release-check.sh` | Builds the release archive and proves it runs on its own |
| `tests/perf.sh` | Response times with 20,000+ jobs |
| `tests/all.sh --e2e` | Runs all of the above in one go |

Tests use SQLite as a stand-in database because it needs no server; **MySQL / MariaDB is the production database**, and `cli/verify.php` checks the real one after every upgrade.

---

## 13. Documentation index

| File | For | Contents |
|---|---|---|
| `docs/user-guide.md` | Everyone | How to use each screen |
| `docs/admin-guide.md` | Administrators | Users, roles, settings, storage fee, carriers |
| `docs/uat-checklist.md` | The client | Step-by-step acceptance checklist |
| `docs/deployment.md` | Server admin | Installing on cPanel, Apache or Nginx |
| `docs/operations.md` | Server admin | Backups, restore, cron, logs, troubleshooting |
| `docs/handover.md` | Owner | What is delivered and what the owner should do |
| `docs/security-review.md` | Owner / IT | Security measures and owner actions |
| `docs/permission-matrix.md` | Administrators | Every permission per role |
| `docs/assumptions.md` | Owner / developer | Every business rule decided with the client, with the version it came in |
| `docs/requirements-traceability.md` | Owner / developer | Each requirement → where it is built → how it is tested |
| `docs/test-plan.md` | Developer | How the software is tested |
| `docs/coding-standards.md`, `docs/ui-guide.md`, `docs/wireframes.md` | Developer | Code and design conventions |
| `CHANGELOG.md` | Everyone | Every version and its upgrade steps |

---

## 14. Support and ownership

* **Developed by:** Softorio, Md Arif Billah
* **Support:** support@softorio.com
* **License:** proprietary. Built for BH Relocation / American Pro Van Line.

For a problem, please send: what you did, what you expected, what happened, a screenshot, and the **version and build** from the page footer.
