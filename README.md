# EvenzA – Event Registration & Attendance System (PHP + MySQL)

Create events, let people register and pay (simulated), check them in with QR codes, and issue certificates.

## Run it in XAMPP
1. Copy the `evenza` folder to `C:\xampp\htdocs\evenza`.
2. Start **Apache** and **MySQL** in XAMPP.
3. In phpMyAdmin, import `database/schema.sql` (creates the `evenza` database and tables), then `database/sample_data.sql` (demo users and events).
4. Check the database settings in `includes/config.php` (XAMPP default: user `root`, empty password).
5. Open `http://localhost/evenza/`.

> `schema.sql` drops and recreates the tables. Do not run it on a database that holds real data.

**Already have a database?** If creating an event reports an unknown column `map_url`, run this once in phpMyAdmin (database `evenza`):

```sql
ALTER TABLE events ADD COLUMN IF NOT EXISTS map_url VARCHAR(500) NULL AFTER venue;
```

Demo accounts: Administrator `admin@evenza.lk` / `Admin@12345`, participant `kasun@example.lk` / `Event@12345`.

## Folder structure
```
evenza/
├── index.php                 entry point (goes to the public events page)
├── events.php                public event list
├── event.php                 one event's page and registration
├── profile.php               my profile (participants and admins)
├── certificate.php           one printable certificate
├── verify.php                check that a certificate is genuine
├── waiver_file.php           opens an uploaded school letter (admin or its owner only)
│
├── auth/                     sign in and accounts
│   ├── login.php  register.php  logout.php
│   └── forgot_password.php  reset_password.php
│
├── participant/              pages for participants
│   ├── dashboard.php         welcome page and summary
│   ├── browse_events.php     find and register for events
│   ├── my_tickets.php        bookings and QR tickets
│   ├── payment.php           demo payment and receipt
│   └── certificates.php      earned and pending certificates
│
├── admin/                    pages for administrators
│   ├── dashboard.php         overview and charts
│   ├── events.php            create, publish and delete events
│   ├── participants.php      manage participants
│   ├── student_letters.php   approve school-student letters
│   ├── checkin.php           QR check-in at the door
│   ├── certificates.php      issue certificates
│   ├── summary.php           events summary
│   ├── reports.php           event reports and CSV export
│   └── event_qr.php          big printable event QR
│
├── includes/                 shared PHP code (blocked from the browser)
│   ├── header.php            ONE header for every page (head, logo, menu, top bar)
│   ├── footer.php            ONE footer for every page (copyright, scripts)
│   ├── config.php            database and app settings
│   ├── db.php                database connection and query helpers
│   ├── auth.php              sessions, login, role checks
│   ├── functions.php         loads the helper files
│   └── helpers/              format, events, bookings, check-in and UI functions
├── assets/
│   ├── css/style.css         one stylesheet for every page
│   ├── images/               logo and favicon (PNG)
│   └── js/                   one script file per feature
├── database/
│   ├── schema.sql            tables
│   └── sample_data.sql       demo data
└── uploads/                  profile photos and school letters (created at run time)
```

Links inside pages are written from the project root (for example `admin/events.php`). Every page sets `<base href>` and `redirect()` adds the project path, so this works at `http://localhost/evenza/` or at a real domain.

## How a page is built
```php
require __DIR__ . '/../includes/auth.php';    // login and helpers
$pageTitle   = 'My page';
$layout      = 'app';                         // 'app', 'public' or 'plain'
$topbarLabel = 'Admin area';
$topbarTitle = 'My page';
require __DIR__ . '/../includes/header.php';
?>
<!-- page content -->
<?php
require __DIR__ . '/../includes/footer.php';
```

## Main features
- Public event browsing with search and category filters.
- Registration with up to 10 seats per booking, one QR ticket per booking, capacity checks and simulated card payment.
- Free tickets for school students with an uploaded recommendation letter, approved by an admin.
- Admin events: create drafts, publish (published events are locked), delete drafts only, no events in the past.
- QR check-in at the door, event summary and event reports (published events only), CSV export.
- Certificates for attended participants, issued by the admin once the event has finished, with an online verify page.
- One purple theme for admin and participant pages, 7-row scrolling lists.

## Notes
- Payments are a demo: no real card is charged. E-mails use PHP `mail()`, which needs a mail server to be configured in XAMPP.
- Change the demo passwords, `CERT_SECRET` and the certificate signer in `includes/config.php` before using it outside a class demo.
