GYMSECURE - PHP LOGIN/REGISTER WITH GMAIL OTP
=============================================

FILES INCLUDED
- index.php
- register.php
- verify_register.php
- resend_register_otp.php
- login.php
- verify_login.php
- resend_login_otp.php
- dashboard.php
- logout.php
- config.php
- db.php
- functions.php
- mailer.php
- database.sql
- composer.json
- assets/style.css

SETUP STEPS FOR XAMPP
1) Copy this folder to: C:\xampp\htdocs\gym_auth_project
2) Open phpMyAdmin
3) Create a database by importing database.sql
4) Edit config.php:
   - DB_NAME
   - DB_USER
   - DB_PASS
   - MAIL_USERNAME
   - MAIL_PASSWORD
   - MAIL_FROM_EMAIL
5) Open terminal inside this project folder and run:
   composer install
6) Start Apache and MySQL in XAMPP
7) Open in browser:
   http://localhost/gym_auth_project/

GMAIL SETUP
- Turn on 2-Step Verification in your Google account
- Create a 16-digit App Password
- Put that app password in MAIL_PASSWORD
- Keep MAIL_HOST = smtp.gmail.com and MAIL_PORT = 587

IMPORTANT
- Do not use your normal Gmail password in MAIL_PASSWORD
- Use the 16-digit app password only
- This project stores passwords securely using password_hash()
- OTP codes are also stored as hashes in the database

COMMON ERROR
If you see: "PHPMailer is not installed yet"
Run this command in the project folder:
composer install
