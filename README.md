# CRMS — Car Rental Marketplace

A full car rental management website built with **HTML, CSS, JavaScript, and PHP + MySQL**, matching the CRMS design mockup (Home, Login, Sign Up, Browse Vehicles, Car Details, Booking/Checkout, Dashboard).

## File Structure

```
crms/
├── index.php, login.php, signup.php, browse-cars.php
├── car-details.php, booking.php, dashboard.php, reports.php
├── receipt.php, receipt_print.php, database.sql
├── db.php, session.php, mail.php, helpers.php
├── header.php, footer.php, style.css
├── main.js, browse.js, car-details.js, booking.js, dashboard.js
├── *_action.php, owner_approval_test.php
└── images and uploaded files (all in this same folder)
```

There are no nested application folders: keep the complete project contents together when deploying.

## Setup Instructions

1. **Install a local PHP + MySQL stack** — XAMPP, MAMP, WAMP, or Laragon all work.
2. Copy the whole `crms/` folder into your server's web root (e.g. `htdocs/crms` for XAMPP).
3. **Create the database**: open phpMyAdmin (or the `mysql` CLI) and import `database.sql`. This creates the `crms_db` database, all tables, and seeds one demo owner account plus 6 sample vehicles.
   ```
   mysql -u root -p < database.sql
   ```
4. For local XAMPP, the database defaults in `db.php` use `root` with no password. For deployment, configure `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASS` as environment variables.
5. Visit `http://localhost/crms/index.php` in your browser.

## Deploying to Render

This app uses PHP and MySQL. Deploy it as a Docker Web Service using the included `Dockerfile`; the container installs PHP 8.2 and PDO MySQL and listens on Render's `PORT`.

1. Make sure the project source available to Render includes `Dockerfile` and `docker-entrypoint.sh`.
2. Select Docker as the runtime/build environment. Do not use a Node runtime or the `php -S` start command.
3. Configure `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASS` using the connection details from an external MySQL-compatible database provider.
4. Import `database.sql` into that database before opening the site.
5. If using SMTP, configure `CRMS_SMTP_USERNAME` and `CRMS_SMTP_PASSWORD` as environment variables. Do not store mail or database credentials in source files.

Render's managed database offering is PostgreSQL; this app currently expects MySQL, so a PostgreSQL connection will not work without adapting the application and schema.

## Demo Login

A seeded car-owner account is included so you can view the Dashboard immediately:
- **Username:** `juma`
- **Password:** `password123`

Or just click **Sign Up** to create your own account.

## How the Pages Connect (the flow)

```
Home (index.php)
  ├─ Hero search bar → Browse Vehicles (with location/date query params)
  ├─ "Login" / "Sign Up" → login.php / signup.php
  └─ Featured vehicle card → Car Details

Login (login.php) ──POST──> login_action.php ──> Dashboard (if valid)
Sign Up (signup.php) ──POST──> signup_action.php ──> Dashboard (auto-login)

Browse Vehicles (browse-cars.php)
  ├─ Live client-side filters (browse.js) + server-side filters (PHP $_GET)
  └─ "View Details" → Car Details (car-details.php?id=X)

Car Details (car-details.php?id=X)
  └─ "Proceed to Booking" (only if Available) → booking.php?id=X

Booking / Checkout (booking.php?id=X)
  ├─ Step 1: Vehicle & Dates (live day/cost calculation)
  ├─ Step 2: Personal Details
  ├─ Step 3: Confirm → POST → book_action.php
  │     → creates booking + pending payment, marks vehicle "Booked"
  └─ Redirects back to Home with a success flash message

Dashboard (dashboard.php) — requires login
  ├─ Stats: My Vehicles / Total Bookings / Total Earnings / Pending Requests
  ├─ Recent Bookings table (from bookings + vehicles, filtered by owner)
  ├─ Recent Payments table (from payments + bookings)
  ├─ My Vehicles table
  └─ "Logout" → logout.php → Login page
```

## Notes

- All forms use **prepared statements (PDO)** to prevent SQL injection.
- Passwords are hashed with PHP's `password_hash()` / verified with `password_verify()`.
- Session-based authentication protects the Dashboard (`require_login()` in `session.php`).
- The booking cost is **recalculated server-side** in `book_action.php` so it can't be tampered with from the browser.
- Vehicle images: add your own photos to the project folder named to match `database.sql` (e.g. `rav4.jpg`, `corolla.jpg`, etc.). Uploaded images are also stored in this folder.
- To add more images to a car's detail-page gallery, insert rows into `vehicle_images` (`vehicle_id`, `image_path`).
- The JS files add interactivity on top of a fully working server-rendered site — every page still works even with JavaScript disabled (filters, forms, etc. all have PHP-side handling too).
