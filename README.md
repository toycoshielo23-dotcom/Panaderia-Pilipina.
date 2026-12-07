# Web-Based Boarding House Management System

A simple PHP-based boarding house management website built to match the requirements in the project brief. It uses JSON files instead of MySQL, supports secure login for the admin and tenants, and includes room management, billing, announcements, and a public landing page.

## Features
- Public landing page with boarding house details, room rates, and house rules
- SEO-ready page headings, meta descriptions, and image alt text support
- Admin dashboard for managing rooms, tenants, bills, digital receipts, and announcements
- Tenant portal showing one tenant profile with monthly bills grouped in its billing history, plus board notifications
- Admin tenant records grouped by room, with per-room tenant counts and unassigned tenant records
- Room photo upload (JPG, PNG, or WEBP up to 5 MB)
- Rent estimate calculator with extra charges and discounts
- Rent pricing per bed, with full-room totals calculated from the room's bed count
- Tenant search and status filters
- Downloadable PDF payment receipts
- Dashboard analytics for occupancy, collections, unpaid balances, overdue bills, and six-month income
- JSON-backed storage for rooms, tenants, users, bills, and announcements
- Local PHP testing via `php -S localhost:8000`

## Default Login Credentials
- Admin: `admin` / `admin123`
- Tenant: `maria` / `tenant123`

## Run locally
```bash
APP_DEMO_SIGNUP_ENABLED=true APP_DEMO_FORGOT_PASSWORD_ENABLED=true php -S localhost:8000
```
Then open:
- `http://localhost:8000/index.php`
- `http://localhost:8000/login.php`

The Gmail verification demo at `http://localhost:8000/signup.php` is available only on localhost because its demo code does not verify Gmail ownership. The login page also supports sign-up with a full name, number, and password. If no matching tenant profile exists, it creates a pending, unassigned tenant account that can log in while waiting for an admin to assign a room.

## Deploy to GitHub Pages
The public landing page is automatically deployed to GitHub Pages when changes are pushed to `main`. The deployment workflow copies the static `index.html`, CSS, and uploaded room photos into a Pages artifact.

Published website: https://toycoshielo23-dotcom.github.io/Panaderia-Pilipina./

GitHub Pages does not execute PHP or store account changes. Its login form submits credentials to the PHP app on Render, which handles authentication and opens the original admin/customer dashboards unchanged. Deploy the PHP app to Render as described below before using the Pages login.

## Deploy full PHP application to Render

1. [Deploy this repository to Render](https://render.com/deploy?repo=https%3A%2F%2Fgithub.com%2Ftoycoshielo23-dotcom%2FPanaderia-Pilipina.) and authorize Render to access it.
2. Confirm the Blueprint settings from `render.yaml` and create the Web Service.
3. Keep the service URL as `panaderia-pilipina.onrender.com` so the GitHub Pages login form can reach it. After deployment, the Pages login form posts to the PHP app, which routes admins and tenants to the existing dashboards.

For persistent JSON data and uploaded room photos, add a paid Render persistent disk mounted at `/var/data` in the service settings. Without a persistent disk, Render may erase storage changes when the service restarts or redeploys.

The included Docker setup listens on Render's `PORT` and stores JSON data and room photos under `/var/data`. On the first start, it copies the repository's existing JSON data and uploads to the disk; later deploys preserve the disk's versions.

## Project Structure
- `index.php` – public landing page
- `login.php` – login page for admin and tenants
- `admin.php` – admin control panel
- `tenant.php` – tenant dashboard
- `includes/bootstrap.php` – shared app logic and JSON helpers
- `assets/css/styles.css` – app styling
- `assets/js/app.js` – page interactions
- `data/` – JSON files used for persistence
- `uploads/rooms/` – room photos uploaded by the admin
