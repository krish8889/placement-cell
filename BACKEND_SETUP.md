# Backend setup

1. Start Apache and MySQL from the XAMPP Control Panel.
2. Open `http://localhost/phpmyadmin`.
3. Import `schema.sql` into phpMyAdmin. It creates the `placement_management` database, tables, and the six placement jobs.
4. Check `db.php` if your MySQL username, password, or host differs from the XAMPP defaults (`root` with no password).
5. Open `http://localhost/management/login.html` to register or log in as a student.
6. Open `http://localhost/management/admin-login.html` for administrator sign-in. Administrator registration is available at `admin-register.html`, and the protected console is at `admin.html`. The default administrator is `admin@placement.local` with password `admin123`.
7. Open `http://localhost/management/company.html` for company registration and login. Company accounts must be approved by an administrator before they can sign in.
8. When an administrator or approved company marks an application as `Selected`, the backend sends an email to the student's registered email address. Configure PHP `mail()` in XAMPP (or connect it to SMTP) for delivery; the selection is still saved if email delivery is unavailable.

The frontend keeps its existing visual design. `api.php` provides separate student, company, and admin registration/login sessions, profile persistence, applications, and contact message storage. Passwords are stored using PHP password hashing, and protected endpoints require the correct authenticated role.
