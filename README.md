# Role-Based IT Support Workflow and Analytics System

This INFO 4190 project is a complete local IT helpdesk prototype for small organizations. It goes beyond basic CRUD by providing role-based workflows, assignment, ticket communication, audit history, SLA tracking, filters, and administrator analytics.

## Technologies

- HTML, CSS, and JavaScript
- PHP 8+ with sessions and PDO
- MySQL or MariaDB
- XAMPP and VS Code

## Setup With XAMPP

1. Start Apache and MySQL from the XAMPP Control Panel.
2. Copy the `it_support_system` folder into `C:\xampp\htdocs\`.
3. Open `http://localhost/phpmyadmin`.
4. Select the **Import** tab and import `database/database.sql`.
5. Open `http://localhost/it_support_system/`.

The default PDO settings in `config/db.php` use the standard local XAMPP MySQL account:

```text
host: localhost
database: it_support_system
username: root
password: empty
```

Update `config/db.php` if your local MySQL settings differ.

## Demo Accounts

| Role | Email | Password |
| --- | --- | --- |
| Administrator | `admin@example.com` | `admin123` |
| Technician | `technician@example.com` | `tech123` |
| Requester | `requester@example.com` | `user123` |

The SQL import stores one-way SHA-256 demo seed passwords so the sample accounts work immediately. On first successful login, the application automatically replaces each seed with a PHP `password_hash()` value. Later logins use `password_verify()`.

## Features

- Role-based login, logout, redirects, and protected pages
- Requester ticket submission with optional attachment
- Priority-based automatic SLA due dates
- Predefined knowledge base suggestions by category
- Admin assignment to technicians
- Controlled ticket status workflow
- Comments and ticket audit history
- Requester, technician, and administrator dashboards
- Search and filters for workflow review
- SLA badges: On Time, Close to Due, Overdue, and Completed
- Admin reports by status, priority, category, and technician
- Overdue, resolved, and average resolution time analytics
- PDO prepared statements, CSRF tokens, HTML escaping, and validated uploads

## Demonstration Flow

1. Log in as the requester and submit a ticket. Show the knowledge base suggestion and automatic due date behavior.
2. Log out and sign in as the administrator. Filter the ticket list, assign the new ticket to the technician, and review the audit history.
3. Log out and sign in as the technician. Open the assigned ticket, add a comment, and move it from Assigned to In Progress and then Resolved.
4. Log back in as the requester. Review the technician comment and close the resolved ticket.
5. Sign in as the administrator and open Reports to show the updated analytics.

## Notes

- Uploads are stored in `uploads/` with randomized filenames.
- Allowed attachments: PDF, PNG, JPG, TXT, DOC, and DOCX, up to 5 MB.
- The application assumes it is hosted at `/it_support_system`. If the folder name changes, update `BASE_URL` in `config/db.php`.
- Re-importing `database/database.sql` resets the demo database.

## Optional Local PHP Checks

If PHP is available on your command line, run:

```powershell
Get-ChildItem -Recurse -Filter *.php | ForEach-Object { php -l $_.FullName }
php tests/functions_test.php
```
