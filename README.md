# EvenzA – Event Registration & Attendance System (PHP + MySQL)

Create events, let people register and pay (simulated), check them in with QR codes, and issue certificates.

## Run it in XAMPP# EvenzA – Event Registration & Attendance System (PHP + MySQL)

Create events, let people register and pay (simulated), check them in with QR codes, and issue certificates.

## Run it in XAMPP
1. Copy the `evenza` folder to `C:\xampp\htdocs\evenza`.
2. Start **Apache** and **MySQL** in XAMPP.
3. In phpMyAdmin, import `database/schema.sql` (creates the `evenza` database and tables), then `database/sample_data.sql` (demo users and events).
4. Check the database settings in `includes/config.php` (XAMPP default: user `root`, empty password).
5. Open `http://localhost/evenza/`.

> `schema.sql` drops and recreates the tables. Do not run it on a database that holds real data.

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
│   ├── config.php            database and app settings
│   ├── db.php                database connection and query helpers
│   ├── auth.php              sessions, login, role checks
│   └── functions.php         layout, event helpers, redirect()
├── assets/
│   ├── css/style.css         one stylesheet for every page
│   └── js/                   auth, check-in, dashboard, events, seats, scroll lists
├── database/
│   ├── schema.sql            tables
│   └── sample_data.sql       demo data
└── uploads/                  profile photos and school letters (created at run time)
```

Links inside pages are written from the project root (for example `admin/events.php`). Every page sets `<base href>` and `redirect()` adds the project path, so this works at `http://localhost/evenza/` or at a real domain.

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
<<<<<<< HEAD
1. Copy the `evenza` folder into `C:\xampp\htdocs\evenza`.
2. Start Apache and MySQL.
3. **If you already have an EvenzA database/data:** do NOT re-import `database/schema.sql`. In phpMyAdmin select the `evenza` database, open **Import**, and import `database/upgrade_existing.sql`. This safe upgrade adds only missing columns and preserves existing rows.
4. **For a brand-new demo database only:** import `database/schema.sql`. Warning: this demo setup file drops and recreates tables, so it deletes existing table data.
5. Confirm the database settings in `includes/config.php`.
6. Open `http://localhost/evenza/`.

## Features
- Public event browsing with category/search filters.
- Participant registration, duplicate-registration prevention, capacity checks, ticket codes and cancellation before an event.
- Simulated payment workflow: no real card details are collected and no real money is processed. Completion confirms the registration and creates a demo reference.
- Participant profile editing with optional phone and profile image (JPG/PNG/WEBP, 2 MB max).
- Admin event CRUD, participant reports per event, concise all-event headcounts and CSV files that open in Excel.
- Attendance and printable/downloadable certificate pages for attendees after completed events.
- Email handoff attempts for registration, payment confirmation and certificate links.
=======
1. Copy the `evenza` folder to `C:\xampp\htdocs\evenza`.
2. Start **Apache** and **MySQL** in XAMPP.
3. In phpMyAdmin, import `database/schema.sql` (creates the `evenza` database and tables), then `database/sample_data.sql` (demo users and events).
4. Check the database settings in `includes/config.php` (XAMPP default: user `root`, empty password).
5. Open `http://localhost/evenza/`.

> `schema.sql` drops and recreates the tables. Do not run it on a database that holds real data.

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
│   ├── config.php            database and app settings
│   ├── db.php                database connection and query helpers
│   ├── auth.php              sessions, login, role checks
│   └── functions.php         layout, event helpers, redirect()
├── assets/
│   ├── css/style.css         one stylesheet for every page
│   └── js/                   auth, check-in, dashboard, events, seats, scroll lists
├── database/
│   ├── schema.sql            tables
│   └── sample_data.sql       demo data
└── uploads/                  profile photos and school letters (created at run time)
```

Links inside pages are written from the project root (for example `admin/events.php`). Every page sets `<base href>` and `redirect()` adds the project path, so this works at `http://localhost/evenza/` or at a real domain.
>>>>>>> 8983187 (Update Evenza project)

## Main features
- Public event browsing with search and category filters.
- Registration with up to 10 seats per booking, one QR ticket per booking, capacity checks and simulated card payment.
- Free tickets for school students with an uploaded recommendation letter, approved by an admin.
- Admin events: create drafts, publish (published events are locked), delete drafts only, no events in the past.
- QR check-in at the door, event summary and event reports (published events only), CSV export.
- Certificates for attended participants, issued by the admin once the event has finished, with an online verify page.
- One purple theme for admin and participant pages, 7-row scrolling lists.

<<<<<<< HEAD
## Project structure
- `dashboard.php` – admin dashboard, approvals, check-in and certificate issuance
- `admin_events.php` – create, view, edit and delete events
- `reports.php` – event-wise participant details and Excel-compatible CSV export
- `participant.php` – browse/register/cancel and view tickets/certificates
- `payment.php` – demo-only payment completion
- `profile.php` – profile details and optional picture
- `certificate.php` – printable certificate page; use the browser print dialog to save as PDF
- `database/schema.sql` – schema and demonstration data for a fresh install (destructive to existing tables)
- `database/upgrade_existing.sql` – safe, repeatable upgrade for an existing database

Bootstrap is used for layout. No real payment gateway or external email service is integrated.


## Participant pages in the full version
- `participant.php`: participant dashboard and earned-certificate count.
- `browse_events.php`: separate upcoming events page with registration.
- `my_tickets.php`: separate registrations/tickets page with payment and status.
- `certificates.php`: separate certificate library with the total earned count and view/print-to-PDF links.
- `certificate.php`: individual printable certificate; only issued certificates can be viewed.

The demo payment is simulated only. Configure PHP mail in XAMPP for actual email delivery.

### Password reset
- The login page's **Forgot Password?** link opens `forgot_password.php`.

### Change Password
The Forgot Password page (`forgot_password.php`) contains one form for the account email, new password, and confirmation. The eye icons show or hide each password. This direct email-based reset is intended only for a university/demo project; a production system should verify ownership using a one-time email reset link before changing a password.


## Multi-seat booking + school-student free tickets
Run these in phpMyAdmin (database `evenza` selected), in this order:
1. `database/upgrade_multi_seat.sql`
2. `database/upgrade_student_letters.sql`

- One person can book up to `MAX_SEATS_PER_BOOKING` (10, in `includes/config.php`) seats per event. Each seat has its own QR; seats booked together are paid together.
- School students choose **School student - No payment** on the event page and upload a recommendation letter (PDF/JPG/PNG/WEBP, 5 MB). They get 1 seat, on their first booking of a paid event.
- Admin reviews letters in **Student letters** (`admin_waivers.php`). Approve = ticket becomes free and the QR appears. Reject = the student can still pay.
- Letters are stored in `uploads/letters/` (blocked from direct access) and opened only through `waiver_file.php` by the admin or the student who uploaded.
=======
## Notes
- Payments are a demo: no real card is charged. E-mails use PHP `mail()`, which needs a mail server to be configured in XAMPP.
- Change the demo passwords, `CERT_SECRET` and the certificate signer in `includes/config.php` before using it outside a class demo.
>>>>>>> 8983187 (Update Evenza project)
