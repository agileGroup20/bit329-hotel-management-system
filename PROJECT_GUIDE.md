# Hotel Desk project guide

This file contains setup and development notes for the BIT 329 hotel management system. Add future project setup and contributor guidance here; keep `README.md` as the original short project description.

## Run with XAMPP

1. Keep or clone this repository inside XAMPP's `htdocs` folder (for example, `C:\xampp\htdocs\bit329-hotel-management-system`).
2. Start **Apache** in the XAMPP Control Panel. No database is needed for the current shell.
3. Open `http://localhost/bit329-hotel-management-system/` in a browser. Use the repository folder name in the URL if it differs.

## Project structure

```text
index.php                  Shared entry point and temporary page routing
assets/css/app.css         Shared styles and design tokens
assets/js/app.js           Shared browser interactions
assets/images/             Images used by the interface
config/                    Local application configuration (do not commit secrets)
database/                  Database schema and setup scripts
includes/                  Shared PHP templates and helpers
pages/guests/              Guest Management stories
pages/rooms/               Room Management stories
pages/reservations/        Reservation Management stories
pages/checkin/              Check-in and Check-out stories
pages/payments/             Payment Management stories
```

The epic folders are starting points for team work. Add screens and behavior as Jira stories are implemented. Keep shared templates reusable so story branches can be integrated cleanly. Add authentication, database configuration, and business rules when their stories are picked up.

## Team workflow

- Start story work from the latest `main` branch.
- Use a short branch name tied to the Jira issue, such as `feature/HMS-12-room-list`.
- Keep each pull request focused on its assigned story and merge through review.

## Local configuration

Do not commit passwords or machine-specific configuration. Keep local values out of tracked files and update this guide when the team agrees on a shared setup process.
