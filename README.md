# UEFBMS · University Event & Facility Booking

A PHP and MySQL application for scheduling campus events. Student groups can propose events for the same room and time. A coordinator chooses a proposal, a facility manager confirms the booking, and the system brings eligible alternatives back for review if the room becomes available again.

[**Launch live demo**](https://shazil-and.github.io/UEFBMS/) · [Run locally](#run-a-local-demo) · [Approval history](docs/images/approval.png) · [Mobile view](docs/images/mobile.png) · [Automated checks](.github/workflows/checks.yml)

**Try a booking conflict.** Switch to **Event Coordinator**, open **Proposal queue** and approve **Design critique**. Switch to **Facility Manager**, open **Facility queue** and reject it with a reason. As **Requester**, open **Notifications** to see why **Introduction to Python** was rejected and then reopened.

The GitHub Pages demo runs PHP in your browser using [WordPress Playground’s PHP WebAssembly runtime](https://github.com/WordPress/wordpress-playground) and a temporary SQLite database. Each tab gets its own sample data. Refresh to reset. The [demo build](demo/build.mjs) replaces sign-in with a role selector. Run the PHP/MySQL application locally to try accounts, two-factor authentication, recovery and persistent multi-user bookings.

![Requester dashboard showing six booking states and upcoming campus events](docs/images/dashboard.png)

## What happens when two groups want the same room?

Suppose the Robotics Society and the Design Club both request Seminar Hall A from 4 to 5 pm.

1. **Submission** — Both proposals enter the coordinator’s queue. Neither holds the room yet.
2. **Coordinator approval** — Approving Robotics reserves the slot. Design receives a rejection with a reason and can withdraw if it no longer wants the room.
3. **Facility decision** — Final approval publishes Robotics on the shared schedule. A rejection releases the hold and returns Design to review.
4. **Cancellation** — If Robotics cancels before the event starts, it leaves the schedule. Design returns to review unless it withdrew or another hold still conflicts.

A title or description edit preserves coordinator approval. Changing the room, date, start time or end time releases the original slot and restarts approval.

| Request list | Decision history |
| --- | --- |
| [![Requests with title, date, facility and status filters](docs/images/requests.png)](docs/images/requests.png) | [![Request detail and chronological approval history](docs/images/approval.png)](docs/images/approval.png) |

## Engineering decisions

- **Concurrency.** InnoDB transactions lock affected facility rows in ID order, then recheck ownership, request version, capacity and overlapping reservations. The overlap rule is `existing_start < requested_end AND existing_end > requested_start`, so a 5 pm booking can follow one ending at 5 pm.
- **Recovery.** Automatically rejected proposals retain a link to the blocking booking. When a hold ends, the service checks for another overlapping reservation before reopening each proposal. Manual rejections remain closed.
- **Access control.** PHP checks role and record visibility on each request. The shared schedule omits private notes and contact details. Notifications and approval history commit with the booking change.
- **Accounts.** Requester registration, editable profiles, password reset, optional authenticator 2FA, locally generated QR codes and single-use backup codes. TOTP secrets are encrypted with a separate key.
- **Interface.** Responsive Bootstrap views, JavaScript availability checks, filterable queues and an unread notification count. Times are displayed in UTC.

## Run a local demo

Use PHP 8.2 with PDO MySQL, mbstring, iconv and OpenSSL, plus MySQL 8 or MariaDB 10.4+. Frontend assets and PHP libraries are included. Node.js is only needed for browser tests.

```bash
git clone https://github.com/shazil-and/UEFBMS.git
cd UEFBMS
mysql -u root -p -e "CREATE DATABASE uefbms CHARACTER SET utf8mb4"
mysql -u root -p uefbms < schema.sql
mysql -u root -p uefbms < demo.sql
```

For XAMPP, create an empty database named `uefbms` in phpMyAdmin and import **schema.sql** followed by **demo.sql**. Run the following commands in PowerShell at the project root with PHP on your PATH.

```powershell
$env:UEFBMS_KEY_FILE = Join-Path $HOME 'uefbms-demo.key'
if (!(Test-Path $env:UEFBMS_KEY_FILE)) {
    php -r "fwrite(fopen(getenv('UEFBMS_KEY_FILE'), 'xb'), random_bytes(32));"
}
php -S 127.0.0.1:3000 -t public
```

On macOS or Linux, use Bash.

```bash
export UEFBMS_KEY_FILE="$HOME/.uefbms-demo.key"
umask 077
test -f "$UEFBMS_KEY_FILE" || php -r "fwrite(fopen(getenv('UEFBMS_KEY_FILE'), 'xb'), random_bytes(32));"
php -S 127.0.0.1:3000 -t public
```

The local defaults are `127.0.0.1`, database `uefbms`, user `root` and a blank database password. If your server uses different credentials, set `DB_HOST`, `DB_NAME`, `DB_USER` and `DB_PASS` before starting PHP. See the [configuration guide](docs/setup.md) for grants, recovery mail and upgrades.

Open [localhost:3000](http://127.0.0.1:3000/). Use separate browser profiles to switch roles during a demo.

| Demo role | Email | Try this |
| --- | --- | --- |
| Requester | requester@campus.edu | [Submit an event](docs/images/booking.png) |
| Event Coordinator | coordinator@campus.edu | Start review and approve a proposal |
| Facility Manager | manager@campus.edu | Verify capacity and approve allocation |
| Administrator | admin@campus.edu | Manage users and facilities, inspect all requests |

The public demo password is `CampusDemo!42`. **Use demo.sql only in an isolated local environment.** Keep database credentials and the encryption key outside version control. Serve only `public/`. A real deployment needs HTTPS, a dedicated database account, configured mail delivery and an enrollment policy. Registration does not verify mailbox ownership.

## Tests

```bash
php qa/validation.php
node --check public/app.js
```

The [Playwright suite](qa/workflow.cjs) exercises five browser sessions across four roles. It checks all six status filters, competing proposals, stale decisions, notifications, edits, withdrawals and schedule removal. It writes test records. Use a fresh test database with `schema.sql`, `demo.sql` and `qa/fixture.sql` in that order. The [CI workflow](.github/workflows/checks.yml) includes the browser installation and server commands.

## Code map

| File | Responsibility |
| --- | --- |
| [public/index.php](public/index.php) | Routing, session checks and CSRF protection |
| [service.php](service.php) | Booking transitions, conflict detection and history |
| [account.php](account.php) · [recovery.php](recovery.php) | Sign-in, authenticator enrollment and recovery |
| [view.php](view.php) · [public/app.js](public/app.js) | Page rendering, validation and live updates |
| [schema.sql](schema.sql) | Tables, constraints and indexes |

Built with assistance from OpenAI Codex for implementation, testing and documentation. Third-party license notices are included in [licenses](licenses/) and the individual [vendor](vendor/) packages.
