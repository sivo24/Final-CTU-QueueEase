# Integrated Student Services and Queue Management System (QueueEase)
### Cebu Technological University – Daanbantayan Campus

A web-based queue and student services management system built for **CTU Daanbantayan Campus**. Students can access campus offices online, generate digital queue tickets, track live serving progress, submit document requests, chat with office staff, and receive real-time in-app and email notifications. Campus staff operate a departmental calling desk with voice announcements and a public lobby TV monitor.

---

## System Highlights & Main Features

### 1. Student Portal (`/student/`)
- **Student Dashboard (`dashboard.php`):** Displays active queue number, current counter serving number, students ahead in line, campus offices catalog, and recent service requests.
- **Digital Queue Ticketing (`queue.php`):** Select an office and service to generate a sequential ticket (e.g., `REG-001`, `CSH-002`). Includes duplicate ticket prevention per department and cancellation options.
- **Printable Queue Slip (`ticket_slip.php`):** Printable ticket receipt with school seal, student details, date/time, and queue instructions.
- **Service Request Tracking (`requests.php`):** Apply for documents (TOR, Certifications, Clearances) online with auto-generated tracking numbers (`REQ-YYYY-XXXX`), status monitoring (*Pending*, *Processing*, *Approved*, *Rejected*), and staff remarks.
- **Office Inquiry Chat (`chat.php` + floating widget):** Real-time messaging with campus offices before submitting requests.
- **In-App & Email Notifications (`notifications.php`):** Alerts when tickets are issued/called/completed/cancelled or when service request statuses change, with per-student email opt-in controls.
- **Profile & Security (`profile.php`):** Update contact details, email preferences, profile photo, and password.
- **Real-Time Serving Popup (`layout_footer.php`):** Live modal alert with audio chime and synthesized voice notification when a student's number is called.

### 2. Administrator & Staff Desk (`/admin/`)
- **Executive Dashboard (`dashboard.php`):** Live statistics on today's queue traffic, waiting students, serving tickets, completed transactions, and pending service requests.
- **Department Queue Calling Desk (`queue_caller.php`):** Call Next / Call This ticket, Complete, No-Show/Cancel, and Web SpeechSynthesis voice re-announcements, with automated student notifications.
- **Service Requests Desk (`requests.php`):** Review student applications, update statuses, and send official remarks.
- **Student Inquiries (`chat.php`):** Reply to student messages per office.
- **Offices & Services Management (`services.php`):** Full CRUD interface (Admin only) for campus departments, locations, counter prefixes, services, requirements, and estimated transaction minutes.
- **Staff Accounts (`staff.php`):** Create and manage departmental staff and administrator accounts (Admin only).
- **Email Notifications & SMTP (`email_settings.php`):** Configure SMTP / PHP `mail()` transport, toggle per-event email triggers, send test emails, and inspect delivery logs (Admin only).

### 3. Public Lobby TV Queue Display (`display.php`)
- Large-screen responsive board designed for campus monitors and kiosks.
- Displays live clock/date and real-time serving status for all active offices (**SAO, REGISTRAR, CLINIC, MIS, CASHIER, SSG**) with audio chime and synthesized voice announcements.

---

## Tech Stack

- **Backend:** PHP 8.0+ (PDO with prepared statements, bcrypt password hashing, built-in SMTP/STARTTLS client)
- **Database:** MySQL / MariaDB
- **Frontend:** HTML5, Tailwind CSS, FontAwesome 6, JavaScript Fetch API, Web Audio API, Web SpeechSynthesis API

---

## Deployment & Setup Instructions

1. **Environment Configuration:**
   - Copy `.env.example` to `.env` in the project root:
     ```bash
     cp .env.example .env
     ```
   - Update `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASS` in `.env` for your target MySQL/MariaDB server.
   - Keep `APP_ENV=production` and `APP_TIMEZONE=Asia/Manila` in production (set `APP_ENV=development` only for local debugging).

2. **Database Setup:**
   - Ensure Apache and MySQL/MariaDB are running.
   - Import `database/schema.sql` into MySQL (creates database `ctu_queue_system` with the 6 campus offices, 23 services, email settings table, and initial administrator account).

3. **Web Server & Permissions:**
   - Apache uses the included `.htaccess` and `assets/uploads/.htaccess` to disable directory listings, block direct access to `.env`, `config/`, `database/`, and `*.sql`, and prevent script execution inside `assets/uploads/`.
   - Ensure `assets/uploads/profiles/` is writable by the web server user.
   - If deploying behind Nginx instead of Apache, mirror the `.htaccess` rules to deny access to `/config`, `/database`, `/\.env`, `/\.git`, and `*.php` under `/assets/uploads/`.

4. **Verify Readiness:**
   - Visit `/health.php` (e.g., `http://localhost/CTUQueueEase/health.php`) and confirm it returns `{"status":"ok","database":"connected",...}`.

5. **Initial Administrator Login & Hardening:**
   - Open `http://localhost/CTUQueueEase/login.php`.
   - Sign in with the bootstrap administrator account (`ADMIN-001` / `admin@ctu.edu.ph`, initial password `password123`).
   - **Immediately change the administrator password** under **My Profile**.
   - Create departmental staff accounts under **Staff Accounts**.

6. **Configure Email Notifications (Optional):**
   - Go to **Admin → Email Notifications** (`admin/email_settings.php`).
   - Switch **Transport Mode** to **SMTP Server**, enter your SMTP host/port/credentials (e.g., Gmail App Password or institutional SMTP), save, and run **Send Test Email Now**.

---

## Project Directory Structure

```text
CTUQueueEase/
├── api/
│   ├── chat.php                  # Live office chat JSON API
│   └── queue_status.php          # Real-time queue status JSON feed
├── assets/
│   ├── css/style.css             # CTU Blue (#003366) & Gold styling
│   ├── images/                   # Campus and office logos
│   ├── js/password-toggle.js     # Show/hide password toggle handler
│   └── uploads/profiles/         # Uploaded user profile photos
├── config/
│   ├── database.php              # PDO connection & database configuration
│   ├── helpers.php               # Session, roles, flash & UI helpers
│   └── mailer.php                # SMTP/mail() engine & notification dispatcher
├── database/
│   └── schema.sql                # Clean production MySQL schema & campus catalog
├── student/
│   ├── dashboard.php             # Student home & active ticket card
│   ├── queue.php                 # Digital queue ticket generator & status
│   ├── ticket_slip.php           # Printable ticket slip / receipt
│   ├── requests.php              # Online service request tracker
│   ├── chat.php                  # Student-to-office inquiry chat
│   ├── notifications.php         # In-app notifications & email preference toggle
│   ├── profile.php               # Student profile & password settings
│   ├── layout_header.php         # Student navigation topbar & sidebar
│   └── layout_footer.php         # Student layout scripts & live alert modal
├── admin/
│   ├── dashboard.php             # Admin analytics & campus department metrics
│   ├── queue_caller.php          # Digital Queue Calling Desk
│   ├── requests.php              # Service request approval & remarks desk
│   ├── chat.php                  # Staff inquiry chat desk
│   ├── services.php              # Offices & Services Catalog CRUD manager
│   ├── staff.php                 # Staff & admin accounts manager
│   ├── email_settings.php        # SMTP config, triggers & email delivery logs
│   ├── profile.php               # Staff/admin profile & password settings
│   ├── layout_header.php         # Admin sidebar & office indicator
│   └── layout_footer.php         # Admin layout closing scripts
├── display.php                   # Public TV display board with chime & TTS voice
├── index.php                     # Campus landing portal
├── login.php                     # Universal login portal
├── register.php                  # Student account registration portal
├── logout.php                    # Session destruction & sign-out
└── README.md                     # System documentation & deployment guide
```
