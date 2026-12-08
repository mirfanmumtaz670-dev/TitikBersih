# TitikBersih

A PHP, MySQL, and Leaflet prototype for mapping waste accumulation points and tracking cleanup activity in Pangkalpinang City.

## Requirements

- Laragon with PHP 8.0+ (PDO MySQL, Fileinfo, and file uploads enabled) and MySQL 8.0+ or MariaDB with spatial `POINT` support.
- Internet access for the Tailwind, Leaflet, Leaflet.heat, OpenStreetMap tile, and Google Fonts CDNs.

## Run in Laragon

1. Copy or clone this project into `C:\laragon\www\TitikBersih`.
2. Start **Apache** and **MySQL** from Laragon.
3. Open phpMyAdmin or HeidiSQL and import `database.sql`. The script creates and seeds `db_pemetaan_sampah`. **It drops and recreates the prototype tables**, so do not import it into a database with data you need to keep.
4. If your local MySQL credentials differ from Laragon's default `root` account with no password, update `config/db.php` or set `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASSWORD` in the PHP environment.
5. Visit `http://localhost/TitikBersih/` (or `http://titikbersih.test/` if you have enabled Laragon auto virtual hosts).

The database connection uses PDO and reports connection details to the PHP error log; API responses do not disclose database credentials or SQL errors.

### Updating an existing database

For an existing installation, back up `db_pemetaan_sampah` and run `migrations/20261209_community_features.sql` once. Do not import `database.sql` over existing data. The migration adds points, photo paths, one-time reward flags, report confirmations, notifications, and badges.

Ensure PHP allows uploads up to 5 MB (`upload_max_filesize=5M`, `post_max_size=8M`) and that Apache can write to `uploads/waste/`. Uploaded images are limited to JPG, PNG, or WebP; `.htaccess` disables directory listing and blocks PHP-family scripts in that folder.

## Demo accounts

All three seeded accounts use the temporary password `password`:

| Role | Phone number |
| --- | --- |
| Citizen (`masyarakat`) | `081200000001` |
| Field officer (`petugas`) | `081200000002` |
| Administrator (`admin`) | `081200000003` |

Change these prototype credentials before exposing the app beyond a trusted local environment. Administrators can add citizen, officer, and admin accounts from the Users tab.

## Features

- Public Pangkalpinang map with status/type filters, marker details, Google Maps links, and citywide counts.
- Citizen report submission with a required before photo, map pin or browser geolocation, report history, and status notifications.
- Upvote confirmations, points, profile badges, and a citizen leaderboard.
- Pin and heatmap views with status/type filters, urgency indicators, and sorting by confirmations.
- Officer task list with after-cleanup photo uploads, collection records, and notifications when locations change status.
- Admin report verification, filterable CSV/print-to-PDF exports, and master-data management for waste types, locations, and users.
- JSON API in `api/index.php`; database connection settings in `config/db.php`.

Coordinates are stored as WKT `POINT(longitude latitude)` values and read with MySQL `ST_X` (longitude) and `ST_Y` (latitude).
