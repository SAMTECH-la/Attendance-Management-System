# Deploy Attendly HR to InfiniteFree

## 1. Create the hosting account and SSL

Add your domain or free subdomain in the InfiniteFree client area. Enable its free SSL certificate and wait until HTTPS works before using the application.

## 2. Create the MySQL database

In the hosting control panel, open **MySQL Databases**, create a database, and copy these exact values:

- MySQL host name (it is normally not `localhost`)
- Database name
- Database username
- Database password

Open phpMyAdmin for that database, select **Import**, and upload `php-app/database.sql`.

The schema intentionally contains no login credentials. Create application users separately with unique bcrypt password hashes before opening the site to users.

## 3. Configure private database access

Copy `php-app-env.example.php`, rename it to `php-app-env.php`, and enter the values from the MySQL Databases panel.

Upload `php-app-env.php` to the account directory immediately above `htdocs`. Never place this file inside `htdocs` and never commit it to Git.

Expected layout:

```text
account-root/
  php-app-env.php
  htdocs/
    index.php
    api.php
    config.php
    .htaccess
    assets/
```

## 4. Upload the application

Using the InfiniteFree File Manager or an FTP client, open the domain's `htdocs` directory. Remove the default placeholder file, then upload the **contents** of `php-app/` into `htdocs`.

Do not upload the old `frontend/`, `backend/`, `node_modules/`, `.git/`, or local environment files.

## 5. Create the first manager securely

Generate a bcrypt hash locally without sending the password anywhere:

```cmd
C:\xampp\php\php.exe -r "echo password_hash('YOUR-STRONG-PASSWORD', PASSWORD_BCRYPT, ['cost'=>12]);"
```

In InfiniteFree phpMyAdmin, run the following after replacing the placeholders:

```sql
INSERT INTO users(name,email,password,role,status)
VALUES ('Your Name','your-email@example.com','PASTE_BCRYPT_HASH','manager','active');
```

Do not paste a plain-text password into SQL.

## 6. Verify production security

- Visit only the `https://` URL.
- Confirm HTTP redirects to HTTPS.
- Confirm directory browsing is forbidden.
- Sign in and test dashboard, attendance, logs, and CSV export.
- Verify the database configuration file cannot be accessed from the web.
- Delete any uploaded SQL files after a successful import (the included `.htaccess` blocks access as defense in depth).
- Back up the database regularly through phpMyAdmin.

## Important platform notes

- Do not use PHP's `php -S` development server for the public site.
- Do not use `localhost` as the MySQL host unless the InfiniteFree panel explicitly says so.
- Remote MySQL access may not be available; use the provided phpMyAdmin.
- Free hosting can impose CPU, database, email, cron, and file limits. This application does not depend on cron or server-side email.

