# EvenzA – Event Registration & Attendance System (PHP + MySQL)

Create events, let people register and pay, check them in with QR codes, and issue certificates.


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
│   ├── my_tickets.php        bookings and QR codes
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
└── uploads/                  profile photos and school letters (created at run time)
```



