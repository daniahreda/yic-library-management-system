# Library Management System — YIC Service Portal (CS381)

A library web app for Yanbu Industrial College: students search books, borrow and return them, and track fines. Admins manage books, loans, overdue items, and students.

Built with plain **HTML5, CSS3, JavaScript, PHP and MySQL (PDO)**, with no frameworks or libraries.

## Setup (Laragon)

1. Copy the `library-system` folder into `C:\laragon\www\`
2. Start **Apache** and **MySQL** in Laragon
3. Open **phpMyAdmin** → **Import** → choose `database/library_system.sql` → **Go**
   - This creates the `library_system` database with sample data. It drops and recreates the 4 tables.
4. Check the database settings in `config/db.php` (default: `root` with no password)
5. Open `http://localhost/library-system/`

## Login Credentials

| Role    | Email                        | Password     |
|---------|------------------------------|--------------|
| Admin   | admin@library.local          | admin123     |
| Student | sara.alharbi@yic.edu.sa      | student123   |
| Student | hind.almutairi@yic.edu.sa    | student123   |

All 11 sample students use the password `student123`. Their emails are in `database/library_system.sql`.

## Features

**Visitor**
- Browse the catalog with search (title / author / category), a category filter, and pagination
- Register a student account

**Student**
- Log in and log out (PHP sessions)
- Borrow a book (14-day loan, up to 3 books at the same time)
- Dashboard with current loans, overdue warnings, return button, fines, and borrowing history

**Admin / Librarian**
- Statistics: total books, available copies, active loans, overdue books
- **Student Search:** search by name, email, or ID to see each student's borrowed books and unpaid fines
- **Student profile:** current loans, fines, and history, plus:
  - **Issue a book** to the student with a chosen due date
  - Return a book
  - Mark a fine as paid
- **Add new student** accounts
- Book management (CRUD): add, edit, and delete (a book that has loan records can't be deleted)
- Loan management (all open loans) and overdue management (days late + fine so far)

## Library Rules
- Loan period: 14 days (`LOAN_DAYS`)
- Fine: 5 SAR per late day (`FINE_PER_DAY`)
- Maximum books at the same time: 3 (`MAX_ACTIVE_LOANS`)
- Loans past their due date are marked **overdue** automatically, and their fine is kept up to date (`refresh_overdue()`)

All rules are set in `config/db.php`.

## Security
- **SQL injection:** every query that uses input is a PDO prepared statement
- **Passwords:** `password_hash()` / `password_verify()`
- **Sessions:** `session_regenerate_id()` on login, plus role checks on every protected page and action
- **XSS:** all output is escaped with `htmlspecialchars()` (the `e()` helper)
- **CSRF:** every POST form carries a token that is checked on the server
- **Validation:** in JavaScript (`js/main.js`) and again in PHP
- All changes (borrow, return, delete, pay) use POST only, never GET links

## Folder Structure

Follows the file structure planned in Phase 1:

```
library-system/
├── config/
│   └── db.php        # PDO connection + shared helpers (sessions, CSRF, validation,
│                     #   library rules, page header/footer)
├── css/
│   └── style.css     # all styles (public pages + admin dashboard)
├── js/
│   └── main.js       # client-side validation + confirmations
├── index.php         # login  |  index.php?register=1 -> student registration
├── catalog.php       # book list (search, filter, pagination)
├── book-details.php  # book details + borrow (book-details.php?id=N)
├── dashboard.php     # student: loans, return, fines, history
├── admin.php         # admin console: student search + profile, issue/return, fines,
│                     #   add student, book CRUD, loans, overdue (all actions via POST "action")
├── logout.php
├── logs/
│   └── activity.log  # server-side PHP audit log (file_put_contents)
└── database/
    └── library_system.sql   # tables + seed data (required Phase 3 deliverable)
```

## Database
4 tables: `users`, `books`, `loans`, `fines`
- `loans.user_id → users`, `loans.book_id → books`
- `fines.loan_id → loans` (UNIQUE: one fine per loan), `fines.user_id → users`
