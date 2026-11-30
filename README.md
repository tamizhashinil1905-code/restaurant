# The Saffron Table — Restaurant Management System

A PHP 8 and MySQL application for restaurant service, kitchen, billing, inventory, and reports. It runs on XAMPP.

## Requirements

- XAMPP with Apache, MySQL/MariaDB, and PHP 8.1 or newer
- Browser with internet access for Bootstrap and Chart.js CDN files

## Install on XAMPP

1. Copy the `restaurant-management` folder into `htdocs` (this copy already lives at `htdocs/newproject/restaurant-management`).
2. Start **Apache** and **MySQL** from the XAMPP Control Panel.
3. Open phpMyAdmin at `http://localhost/phpmyadmin`.
4. Import `database/restaurant_management.sql`. This creates the `restaurant_management` database, tables, roles, and starter logins.
5. If MySQL is not using user `root` with an empty password, edit `config/database.php`.
6. Open `http://localhost/newproject/restaurant-management/`.

Uploaded dish photos are stored in `assets/uploads/`. PHP execution in that folder is disabled.

## Test logins

| Role | Username | Password |
| --- | --- | --- |
| Administrator | admin | Admin@123 |
| Staff | staff | Staff@123 |
| Kitchen | kitchen | Kitchen@123 |

Change these passwords after the first sign-in. The login screen shows the same accounts for local testing.

## What each role can do

- **Admin:** users, employees, settings, menu, tables, orders, kitchen, customers, reservations, inventory, billing, and reports.
- **Staff:** menu viewing, tables, orders, customers, reservations, and billing. Menu, inventory, reports, users, and settings stay with the administrator.
- **Kitchen:** incoming tickets, preparation status, and ready status. The kitchen board refreshes every 15 seconds.

## Module test path

1. Sign in as `admin`.
2. **Menu:** add a category if needed, then add a veg and a non-veg dish with a JPG or PNG under 2 MB. Search and filter the list. Toggle availability.
3. **Tables:** confirm T1–T8, then add another table and mark one reserved.
4. **Customers:** add a guest with a mobile number.
5. **Reservations:** book that guest on a table. Try the same table and overlapping time; the second booking is rejected.
6. **Orders:** create an order with several quantities, a percent discount, and a table. Confirm the GST total on the ticket.
7. **Kitchen:** sign in as `kitchen` (or use the Kitchen page as admin). Start the ticket, then mark it ready.
8. **Orders:** as staff or admin, mark the ticket served, then completed. The table returns to available when it has no open ticket.
9. **Billing:** record a cash, UPI, or card payment. Print the bill and use Download.
10. **Inventory:** add an ingredient with a minimum level, receive stock, then use stock. A low-stock flag appears at or below the minimum, and the movement is listed in history.
11. **Reports:** switch daily, weekly, and monthly sales, then export CSV. Repeat for orders, popular items, payments, and inventory.
12. **Users:** create a staff account, sign in with it, and confirm the admin pages are refused.
13. **Change password** from the user menu, then sign in with the new password.

## Security notes here.

- Passwords are stored with `password_hash()` and checked with `password_verify()`.
- Database access uses PDO prepared statements.
- Forms use CSRF tokens. Output is escaped.
- Sessions use HttpOnly cookies, regenerate on login, and expire after two idle hours.
- Five failed logins pause further attempts for five minutes.
- Dish uploads are limited to JPEG, PNG, WEBP, and GIF files of 2 MB, checked by MIME type.
