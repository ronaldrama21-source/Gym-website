# GymFitness Management System - Setup Guide

## 📋 Prerequisites

Before you begin, make sure you have the following installed on your system:

1. **WAMP Server** (Windows, Apache, MySQL, PHP)
   - Download from: https://www.wampserver.com/en/
   - Includes: Apache, MySQL/MariaDB, PHP

2. **Web Browser** (Chrome, Firefox, Edge, etc.)

3. **Text Editor** (Optional - for configuration)
   - VS Code, Sublime Text, Notepad++, etc.

---

## 🚀 Installation Steps

### Step 1: Install WAMP Server

1. Download WAMP from https://www.wampserver.com/en/
2. Run the installer (may require Visual C++ Redistributable)
3. Install to default location: `C:\wamp64` (or `C:\wamp`)
4. Launch WAMP Server
5. Wait for the WAMP icon in system tray to turn **GREEN**
   - Red = Services stopped
   - Orange = Some services running
   - Green = All services running

### Step 2: Copy Project Files

1. Copy your entire project folder to WAMP's `www` directory:
   ```
   C:\wamp64\www\securityproject\
   ```
   (or `C:\wamp\www\securityproject\` for 32-bit version)

2. Your folder structure should look like:
   ```
   C:\wamp64\www\securityproject\
   ├── admin/
   ├── user/
   ├── assets/
   ├── PHPMailer-master/
   ├── login.php
   ├── register.php
   ├── config.php
   ├── schema.sql
   └── ... (other files)
   ```

### Step 3: Create Database

1. Open your web browser and go to: **http://localhost/phpmyadmin**

2. Click on **"New"** in the left sidebar

3. Create a new database:
   - Database name: `securitydatabase`
   - Collation: `utf8mb4_unicode_ci`
   - Click **"Create"**

### Step 4: Import Database Schema

1. In phpMyAdmin, select the `securitydatabase` database you just created

2. Click on the **"Import"** tab

3. Click **"Choose File"** and select: `schema.sql` from your project folder

4. Click **"Go"** at the bottom to import

5. You should see a success message and all tables created

### Step 5: Configure Database Connection

1. Open `config.php` in your text editor

2. Update these settings if needed (default should work):
   ```php
   define('DB_HOST', '127.0.0.1');
   define('DB_NAME', 'securitydatabase');
   define('DB_USER', 'root');
   define('DB_PASS', '');  // Empty for default XAMPP
   define('DB_PORT', '3306');
   ```

3. Update the APP_URL to match your setup:
   ```php
   define('APP_URL', 'http://localhost/securityproject');
   ```

### Step 6: Configure Email (Optional but Recommended)

For OTP email functionality to work, you need to configure Gmail SMTP:

1. Open `config.php`

2. Update email settings:
   ```php
   define('MAIL_HOST', 'smtp.gmail.com');
   define('MAIL_PORT', 587);
   define('MAIL_USERNAME', 'your-email@gmail.com');
   define('MAIL_PASSWORD', 'your-app-password');  // See note below
   define('MAIL_FROM_EMAIL', 'your-email@gmail.com');
   define('MAIL_FROM_NAME', 'GymFitness Auth');
   ```

3. **Important**: You need a Gmail App Password (not your regular password)
   - Go to: https://myaccount.google.com/apppasswords
   - Sign in to your Google Account
   - Create a new app password for "Mail"
   - Copy the 16-character password
   - Use this password in `MAIL_PASSWORD`

---

## 🎯 Access the System

### User Access

1. Open your browser and go to: **http://localhost/securityproject**

2. You'll see the login page

3. Click **"Register here"** to create a new account

4. Fill in the registration form:
   - Full Name
   - Email Address
   - Password (minimum 8 characters)
   - Confirm Password

5. Click **"Start Your Fitness Journey"**

6. Check your email for the OTP code

7. Enter the OTP to verify your account

8. Login with your credentials

9. You'll receive another OTP for login verification

### Admin Access

1. Go to: **http://localhost/securityproject/login.php**

2. Use the default admin credentials:
   - **Email**: `admin@gym.local`
   - **Password**: `admin123`

3. Enter the OTP sent to the admin email

4. You'll be redirected to the admin dashboard

---

## 📊 Database Tables Overview

The system includes the following main tables:

- **users** - User accounts (members and admins)
- **otp_codes** - Two-factor authentication codes
- **membership_plans** - Available gym membership plans
- **memberships** - User membership subscriptions
- **membership_applications** - Membership requests
- **payments** - Payment transactions
- **class_schedules** - Gym class schedules
- **class_bookings** - User class registrations
- **workout_plans** - Available workout programs
- **member_progress** - User fitness progress tracking
- **attendance** - Check-in/check-out records
- **gym_tips** - Fitness tips and articles

---

## 🔧 Troubleshooting

### Problem: "Database connection failed"

**Solution:**
- Make sure WAMP icon is GREEN (all services running)
- Left-click WAMP icon → MySQL → Service → Start/Resume Service
- Check database credentials in `config.php`
- Verify database name is `securitydatabase`
- Default MySQL password in WAMP is empty (blank)

### Problem: "OTP email not sending"

**Solution:**
- Check your Gmail App Password is correct
- Make sure you're using App Password, not regular password
- Check `MAIL_USERNAME` and `MAIL_FROM_EMAIL` match
- Verify your internet connection

### Problem: "Page not found" or 404 errors

**Solution:**
- Check WAMP icon is GREEN (Apache running)
- Verify project is in `C:\wamp64\www\securityproject\`
- Check the URL: `http://localhost/securityproject`
- Clear browser cache
- Try clicking WAMP icon → Localhost to open the WAMP homepage

### Problem: "Session timeout" or "CSRF token invalid"

**Solution:**
- Clear browser cookies
- Make sure cookies are enabled
- Restart Apache: Left-click WAMP icon → Apache → Service → Restart Service
- Check PHP session is working

### Problem: Can't access admin dashboard

**Solution:**
- Make sure you imported `schema.sql` completely
- Check if admin user exists in database
- Try resetting admin password in phpMyAdmin

---

## 🎨 Features Overview

### User Features
- ✅ Secure registration with email OTP verification
- ✅ Two-factor authentication for login
- ✅ View and apply for membership plans
- ✅ Book gym classes
- ✅ Track fitness progress
- ✅ View workout plans
- ✅ Check attendance history
- ✅ Make payments
- ✅ Read gym tips and articles

### Admin Features
- ✅ Manage users and memberships
- ✅ Create and manage membership plans
- ✅ Schedule gym classes
- ✅ Create workout plans
- ✅ Track member progress
- ✅ View payment records
- ✅ Generate reports
- ✅ Publish gym tips and articles
- ✅ Monitor attendance

---

## 🔐 Security Features

- Password hashing with bcrypt
- Two-factor authentication (OTP via email)
- CSRF protection on all forms
- Session management with timeout
- SQL injection prevention (prepared statements)
- XSS protection (output escaping)
- Secure password reset functionality

---

## 📱 System Requirements

- **PHP**: 7.4 or higher
- **MySQL**: 5.7 or higher / MariaDB 10.2 or higher
- **Apache**: 2.4 or higher
- **Browser**: Modern browser with JavaScript enabled

---

## 🆘 Need Help?

If you encounter any issues:

1. Check the troubleshooting section above
2. Verify all installation steps were completed
3. Check Apache and MySQL error logs:
   - Left-click WAMP icon → Apache → Apache error log
   - Left-click WAMP icon → MySQL → MySQL log
4. Make sure all required PHP extensions are enabled:
   - Left-click WAMP icon → PHP → PHP extensions
   - Enable: mysqli, openssl, mbstring, curl

---

## 📝 Default Credentials

### Admin Account
- **Email**: admin@gym.local
- **Password**: admin123
- **Role**: Administrator

**⚠️ Important**: Change the admin password after first login!

---

## 🎉 You're All Set!

Your GymFitness Management System is now ready to use. Enjoy managing your gym efficiently!
