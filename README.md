# CRMS — Car Rental Marketplace

A full car rental management website built with **HTML, CSS, JavaScript, and PHP + MySQL/PostgreSQL**, matching the CRMS design mockup (Home, Login, Sign Up, Browse Vehicles, Car Details, Booking/Checkout, Dashboard).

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
4. For local XAMPP, `db.php` defaults to MySQL with `root` and no password. Set `DB_DRIVER=pgsql` to use PostgreSQL instead.
5. Visit `http://localhost/crms/index.php` in your browser.

## Deploying to Render

This app can use MySQL locally or PostgreSQL on Render. Deploy it as a Docker Web Service using the included `Dockerfile`; the container installs PHP 8.2, PDO MySQL, and PDO PostgreSQL and listens on Render's `PORT`.

1. Make sure the project source available to Render includes `Dockerfile` and `docker-entrypoint.sh`.
2. Select Docker as the runtime/build environment. Do not use a Node runtime or the `php -S` start command.
3. Create a PostgreSQL database in Render and use its **Internal** connection details for the web service.
4. Set `DB_DRIVER=pgsql` and `DATABASE_URL` in the web service's Environment settings using the database's internal URL. Alternatively, set `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASS` individually. Set `DB_SSLMODE=require` only when your database provider requires SSL.
5. On the first request, if the PostgreSQL database has no `users` table, `db.php` initializes it from `database.postgres.sql`, including the demo accounts and vehicles.
6. If using SMTP, configure `CRMS_SMTP_USERNAME` and `CRMS_SMTP_PASSWORD` as environment variables. Do not store mail or database credentials in source files.

For local MySQL, continue importing `database.sql`; for Render PostgreSQL, use `database.postgres.sql`. Keep the credentials and SQL schema for each database separate.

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
- The six sample vehicles use local, representative model photos (`rav4.jpg`, `corolla.jpg`, `ranger.jpg`, `xtrail.jpg`, `fit.jpg`, and `prado.jpg`). These are stock examples, not photos of the individual rental vehicles, and their model years may differ from the sample listings. Uploaded owner photos are also stored in this folder.
- To add more images to a car's detail-page gallery, insert rows into `vehicle_images` (`vehicle_id`, `image_path`).
- The JS files add interactivity on top of a fully working server-rendered site — every page still works even with JavaScript disabled (filters, forms, etc. all have PHP-side handling too).

### Sample vehicle photo credits

- `rav4.jpg`: [2024 Toyota RAV4 Prime XSE Premium](https://commons.wikimedia.org/wiki/File:2024_Toyota_RAV4_Prime_XSE_Premium_in_Silver_Sky_with_Midnight_Black_roof,_front_left.jpg), Mr.choppers, [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/).
- `corolla.jpg`: [Toyota Corolla Hybrid (E210)](https://commons.wikimedia.org/wiki/File:Toyota_Corolla_Hybrid_(E210)_IMG_4338.jpg), Alexander Migl, [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/).
- `ranger.jpg`: [Ford Ranger 2.0 EcoBlue 4WD Wildtrak X](https://commons.wikimedia.org/wiki/File:Ford_Ranger_2.0_EcoBlue_4WD_Wildtrak_X_(IV)_%E2%80%93_f_12102024.jpg), © M 93, [CC BY-SA 3.0 DE](https://creativecommons.org/licenses/by-sa/3.0/de/deed.en).
- `xtrail.jpg`: [2023 Nissan X-Trail Ti](https://commons.wikimedia.org/wiki/File:2023_Nissan_X-Trail_Ti_front.jpg), LuvsMG481, [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/).
- `fit.jpg`: [Honda Jazz Hybrid Executive (IV)](https://commons.wikimedia.org/wiki/File:Honda_Jazz_Hybrid_Executive_(IV)_%E2%80%93_f_18102020.jpg), © M 93, [CC BY-SA 3.0 DE](https://creativecommons.org/licenses/by-sa/3.0/de/deed.en).
- `prado.jpg`: [2024 Toyota Land Cruiser 250 VX](https://commons.wikimedia.org/wiki/File:2024_Toyota_Land_Cruiser_250_VX_in_Platinum_White_Pearl_Mica,_front_left.jpg), Mr.choppers, [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/).
