# Photography Booking Management System (PBMS V2)

## Project Description

The Photography Booking Management System is a web-based system developed to simplify the process of managing photography services, packages, bookings, and customer records. It provides separate interfaces for administrators and clients.

## System Features

### Administrator
- Admin Dashboard
- Booking Management
- Booking Status History
- Calendar Management
- Photography Package Management
- Gallery Management
- User Management
- Notifications
- Reports

### Client
- Account Registration and Login
- Client Dashboard
- Browse Photography Packages
- Book Photography Services
- View and Manage Bookings
- View Photography Gallery
- Receive Notifications
- Profile Management

## Technologies Used

- HTML
- CSS
- JavaScript
- PHP
- MySQL / MariaDB
- XAMPP

## System Requirements

- XAMPP
- PHP 8.2 or compatible version
- MySQL or MariaDB
- Web Browser

## Installation and Setup

1. Download or clone this repository.
2. Place the project folder inside C:\xampp\htdocs.
3. Make sure the project folder is named pbms_v2.
4. Start Apache and MySQL in XAMPP.
5. Open http://localhost/phpmyadmin/.
6. Create a database named pbms_v2.
7. Import database/pbms_v2.sql into the database.
8. Copy config/db.example.php and rename the copied file to db.php.
9. Update config/db.php according to your local database settings.
10. Open http://localhost/pbms_v2/ in your browser.

## Database Configuration

Default example configuration:

- Host: 127.0.0.1
- Username: root
- Password: empty
- Database: pbms_v2
- Port: 3307

The database port may be changed depending on your local MySQL configuration.

## Database Tables

- bookings
- booking_status_history
- gallery
- notifications
- packages
- package_images
- package_price_details
- users

## Database and Security Notes

The included SQL file contains the database structure only. Existing user accounts, passwords, and booking records are excluded for privacy and security purposes.

An administrator account and photography packages must be set up after importing the database.

The actual database configuration file is excluded from the repository to protect database credentials.

## Project Purpose

This system was developed as an academic project to provide an organized and convenient way of managing photography bookings and services.