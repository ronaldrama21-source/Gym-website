-- =====================================================
-- GYM MANAGEMENT SYSTEM - COMPLETE DATABASE SCHEMA
-- =====================================================
-- This file contains all tables for the gym management system
-- Run this script to create the complete database structure

-- Create database
CREATE DATABASE IF NOT EXISTS securitydatabase CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE securitydatabase

-- =====================================================
-- CORE AUTHENTICATION TABLES
-- =====================================================

-- Users table (core authentication)
CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    phone_number VARCHAR(20) NULL DEFAULT NULL,
    password_hash VARCHAR(255) NOT NULL,
    is_verified TINYINT(1) NOT NULL DEFAULT 0,
    role VARCHAR(20) DEFAULT 'user',
    reset_token VARCHAR(64) NULL DEFAULT NULL,
    reset_token_expires DATETIME NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_email (email),
    INDEX idx_phone (phone_number),
    INDEX idx_reset_token (reset_token),
    INDEX idx_role (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- OTP codes for two-factor authentication
CREATE TABLE IF NOT EXISTS otp_codes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    purpose ENUM('register', 'login') NOT NULL,
    delivery_method ENUM('email', 'sms') NOT NULL DEFAULT 'email',
    otp_hash VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_otp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_purpose (user_id, purpose),
    INDEX idx_expires (expires_at),
    INDEX idx_delivery (delivery_method)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- MEMBERSHIP MANAGEMENT TABLES
-- =====================================================

-- Membership plans
CREATE TABLE IF NOT EXISTS membership_plans (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    description TEXT DEFAULT NULL,
    duration_months INT NOT NULL DEFAULT 1,
    price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    sessions_per_week INT DEFAULT NULL,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- User memberships
CREATE TABLE IF NOT EXISTS memberships (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    plan_id INT DEFAULT NULL,
    plan_name VARCHAR(150) DEFAULT NULL,
    start_date DATE DEFAULT NULL,
    end_date DATE DEFAULT NULL,
    status ENUM('active','expired','cancelled','pending') NOT NULL DEFAULT 'pending',
    amount DECIMAL(10,2) DEFAULT NULL,
    payment_status ENUM('pending','paid','failed') NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_membership_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_membership_plan FOREIGN KEY (plan_id) REFERENCES membership_plans(id) ON DELETE SET NULL,
    INDEX idx_user_id (user_id),
    INDEX idx_plan_id (plan_id),
    INDEX idx_status (status),
    INDEX idx_dates (start_date, end_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Membership applications
CREATE TABLE IF NOT EXISTS membership_applications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    plan_id INT DEFAULT NULL,
    plan_name VARCHAR(150) DEFAULT NULL,
    full_name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL,
    phone VARCHAR(20) DEFAULT NULL,
    emergency_contact VARCHAR(120) DEFAULT NULL,
    emergency_phone VARCHAR(20) DEFAULT NULL,
    medical_conditions TEXT DEFAULT NULL,
    fitness_goals TEXT DEFAULT NULL,
    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    admin_notes TEXT DEFAULT NULL,
    applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    processed_at TIMESTAMP NULL DEFAULT NULL,
    processed_by INT UNSIGNED DEFAULT NULL,
    CONSTRAINT fk_application_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_application_plan FOREIGN KEY (plan_id) REFERENCES membership_plans(id) ON DELETE SET NULL,
    CONSTRAINT fk_application_processor FOREIGN KEY (processed_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_user_id (user_id),
    INDEX idx_status (status),
    INDEX idx_applied_at (applied_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- PAYMENT MANAGEMENT TABLES
-- =====================================================

-- Payments
CREATE TABLE IF NOT EXISTS payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    membership_id INT DEFAULT NULL,
    booking_id INT DEFAULT NULL,
    amount DECIMAL(10,2) NOT NULL,
    payment_method ENUM('cash','card','bank_transfer','online') DEFAULT 'cash',
    transaction_id VARCHAR(100) DEFAULT NULL,
    status ENUM('pending','completed','failed','refunded') NOT NULL DEFAULT 'pending',
    payment_date DATETIME DEFAULT NULL,
    description TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_payment_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_payment_membership FOREIGN KEY (membership_id) REFERENCES memberships(id) ON DELETE SET NULL,
    INDEX idx_user_id (user_id),
    INDEX idx_status (status),
    INDEX idx_payment_date (payment_date),
    INDEX idx_transaction_id (transaction_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- =====================================================
-- CLASS MANAGEMENT TABLES
-- =====================================================

-- Class schedules
CREATE TABLE IF NOT EXISTS class_schedules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    class_name VARCHAR(150) NOT NULL,
    trainer_name VARCHAR(150) NOT NULL,
    class_date DATE NOT NULL,
    schedule_day ENUM('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday') NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    duration_value INT NOT NULL DEFAULT 1,
    duration_unit ENUM('day','week','month') NOT NULL DEFAULT 'week',
    end_date DATE NOT NULL,
    room_name VARCHAR(100) DEFAULT NULL,
    capacity INT NOT NULL DEFAULT 10,
    level ENUM('All Levels','Beginner','Intermediate','Advanced') NOT NULL DEFAULT 'All Levels',
    class_fee DECIMAL(10,2) DEFAULT 0.00,
    status ENUM('active','draft','inactive') NOT NULL DEFAULT 'active',
    description TEXT DEFAULT NULL,
    created_by INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_schedule_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_class_date (class_date),
    INDEX idx_schedule_day (schedule_day),
    INDEX idx_status (status),
    INDEX idx_trainer (trainer_name),
    INDEX idx_dates (class_date, end_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Class schedule requests (user-submitted requests for new classes)
CREATE TABLE IF NOT EXISTS class_schedule_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    class_name VARCHAR(150) NOT NULL,
    trainer_name VARCHAR(100) DEFAULT NULL,
    class_date DATE NOT NULL,
    schedule_day VARCHAR(20) DEFAULT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    duration_value INT DEFAULT 1,
    duration_unit VARCHAR(20) DEFAULT 'week',
    end_date DATE DEFAULT NULL,
    room_name VARCHAR(100) DEFAULT NULL,
    level VARCHAR(50) DEFAULT 'All Levels',
    capacity INT DEFAULT 10,
    class_fee DECIMAL(10,2) DEFAULT 0.00,
    description TEXT DEFAULT NULL,
    status ENUM('pending','approved','rejected') DEFAULT 'pending',
    admin_notes TEXT DEFAULT NULL,
    requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    reviewed_at TIMESTAMP NULL DEFAULT NULL,
    reviewed_by INT UNSIGNED NULL,
    INDEX idx_user_id (user_id),
    INDEX idx_status (status),
    INDEX idx_class_date (class_date),
    CONSTRAINT fk_class_request_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_class_request_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Class bookings
CREATE TABLE IF NOT EXISTS class_bookings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    schedule_id INT NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    payment_status ENUM('pending','paid','waived') NOT NULL DEFAULT 'pending',
    booking_status ENUM('active','cancelled') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_booking_schedule FOREIGN KEY (schedule_id) REFERENCES class_schedules(id) ON DELETE CASCADE,
    CONSTRAINT fk_booking_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_schedule_id (schedule_id),
    INDEX idx_user_id (user_id),
    INDEX idx_payment_status (payment_status),
    INDEX idx_booking_status (booking_status),
    UNIQUE KEY unique_user_schedule (user_id, schedule_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- WORKOUT MANAGEMENT TABLES
-- =====================================================

-- Workout plans
CREATE TABLE IF NOT EXISTS workout_plans (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    goal VARCHAR(100) NOT NULL,
    difficulty ENUM('Beginner','Intermediate','Advanced') NOT NULL DEFAULT 'Beginner',
    duration_weeks INT NOT NULL DEFAULT 4,
    days_per_week INT NOT NULL DEFAULT 3,
    description TEXT NULL,
    status ENUM('active','draft','inactive') NOT NULL DEFAULT 'draft',
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_workout_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_goal (goal),
    INDEX idx_difficulty (difficulty),
    INDEX idx_status (status),
    INDEX idx_created_by (created_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- =====================================================
-- PROGRESS TRACKING TABLES
-- =====================================================

-- User workout notes (personal notes about workouts)
CREATE TABLE IF NOT EXISTS workout_notes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    note_content TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_user_id (user_id),
    CONSTRAINT fk_workout_note_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Member progress trackingT NULL,
    workout_plan_id INT NOT NULL,
    plan_title VARCHAR(150) NOT NULL,
    plan_goal VARCHAR(100) DEFAULT NULL,
    plan_difficulty VARCHAR(20) DEFAULT NULL,
    plan_duration_weeks INT DEFAULT NULL,
    plan_days_per_week INT DEFAULT NULL,
    plan_description TEXT DEFAULT NULL,
    selected_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_user_plan (user_id, workout_plan_id),
    INDEX idx_user_id (user_id),
    INDEX idx_workout_plan_id (workout_plan_id),
    CONSTRAINT fk_selected_plan_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_selected_plan_workout FOREIGN KEY (workout_plan_id) REFERENCES workout_plans(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- PROGRESS TRACKING TABLES
-- =====================================================

-- Member progress tracking
CREATE TABLE IF NOT EXISTS member_progress (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    current_weight DECIMAL(6,2) DEFAULT NULL,
    target_weight DECIMAL(6,2) DEFAULT NULL,
    body_fat DECIMAL(5,2) DEFAULT NULL,
    bmi DECIMAL(5,2) DEFAULT NULL,
    goal VARCHAR(150) DEFAULT NULL,
    result_status ENUM('improving','stable','needs_attention','completed') NOT NULL DEFAULT 'stable',
    progress_notes TEXT DEFAULT NULL,
    recorded_at DATE NOT NULL,
    created_by INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_progress_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_progress_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_user_id (user_id),
    INDEX idx_recorded_at (recorded_at),
    INDEX idx_result_status (result_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- ADDITIONAL TABLES FOR ENHANCED FUNCTIONALITY
-- =====================================================

-- User selected workout plans
CREATE TABLE IF NOT EXISTS user_selected_plans (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    plan_id INT NOT NULL,
    selected_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    status ENUM('active','completed','paused') DEFAULT 'active',
    CONSTRAINT fk_user_plan_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_user_plan_plan FOREIGN KEY (plan_id) REFERENCES workout_plans(id) ON DELETE CASCADE,
    UNIQUE KEY unique_user_active_plan (user_id, status),
    INDEX idx_user_id (user_id),
    INDEX idx_plan_id (plan_id),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Workout notes
CREATE TABLE IF NOT EXISTS workout_notes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    plan_id INT DEFAULT NULL,
    note_text TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_workout_note_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_workout_note_plan FOREIGN KEY (plan_id) REFERENCES workout_plans(id) ON DELETE SET NULL,
    INDEX idx_user_id (user_id),
    INDEX idx_plan_id (plan_id),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Class schedule requests
CREATE TABLE IF NOT EXISTS class_schedule_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    class_name VARCHAR(150) NOT NULL,
    class_date DATE NOT NULL,
    schedule_day ENUM('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday') NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    duration_value INT NOT NULL DEFAULT 1,
    duration_unit ENUM('day','week','month') NOT NULL DEFAULT 'week',
    end_date DATE NOT NULL,
    room_name VARCHAR(100) DEFAULT NULL,
    level VARCHAR(50) DEFAULT 'All Levels',
    capacity INT DEFAULT 10,
    class_fee DECIMAL(10,2) DEFAULT 0.00,
    description TEXT DEFAULT NULL,
    status ENUM('pending','approved','rejected') DEFAULT 'pending',
    admin_notes TEXT DEFAULT NULL,
    trainer_name VARCHAR(150) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    processed_by INT UNSIGNED DEFAULT NULL,
    processed_at TIMESTAMP NULL DEFAULT NULL,
    CONSTRAINT fk_request_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_request_processor FOREIGN KEY (processed_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_user_id (user_id),
    INDEX idx_status (status),
    INDEX idx_class_date (class_date),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Enhanced attendance table with booking and schedule references
CREATE TABLE IF NOT EXISTS attendance (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    booking_id INT DEFAULT NULL,
    schedule_id INT DEFAULT NULL,
    check_in_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    check_out_time TIMESTAMP NULL,
    status ENUM('present','absent','late') DEFAULT 'present',
    notes TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_attendance_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_attendance_booking FOREIGN KEY (booking_id) REFERENCES class_bookings(id) ON DELETE SET NULL,
    CONSTRAINT fk_attendance_schedule FOREIGN KEY (schedule_id) REFERENCES class_schedules(id) ON DELETE SET NULL,
    INDEX idx_user_id (user_id),
    INDEX idx_booking_id (booking_id),
    INDEX idx_schedule_id (schedule_id),
    INDEX idx_check_in_time (check_in_time),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Progress tracking (alternative table name used in some files)
CREATE TABLE IF NOT EXISTS progress (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    title VARCHAR(150) NOT NULL,
    description TEXT DEFAULT NULL,
    progress_value DECIMAL(8,2) DEFAULT NULL,
    target_value DECIMAL(8,2) DEFAULT NULL,
    unit VARCHAR(20) DEFAULT NULL,
    progress_date DATE NOT NULL,
    status ENUM('in_progress','completed','paused') NOT NULL DEFAULT 'in_progress',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_progress_alt_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id),
    INDEX idx_progress_date (progress_date),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- =====================================================
-- CONTENT MANAGEMENT TABLES
-- =====================================================

-- Gym tips and articles
CREATE TABLE IF NOT EXISTS gym_tips (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(180) NOT NULL,
    category VARCHAR(100) DEFAULT NULL,
    target_goal VARCHAR(120) DEFAULT NULL,
    summary TEXT DEFAULT NULL,
    content LONGTEXT NOT NULL,
    status ENUM('published','draft','archived') NOT NULL DEFAULT 'draft',
    created_by INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_tip_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_category (category),
    INDEX idx_target_goal (target_goal),
    INDEX idx_status (status),
    INDEX idx_created_by (created_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- ATTENDANCE TRACKING TABLES
-- =====================================================

-- Attendance tracking
CREATE TABLE IF NOT EXISTS attendance (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    check_in_time DATETIME NOT NULL,
    check_out_time DATETIME DEFAULT NULL,
    duration_minutes INT DEFAULT NULL,
    activity_type VARCHAR(100) DEFAULT NULL,
    notes TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_attendance_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id),
    INDEX idx_check_in_time (check_in_time),
    INDEX idx_activity_type (activity_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- SAMPLE DATA (OPTIONAL)
-- =====================================================

-- Insert default admin user (password: admin123)
INSERT IGNORE INTO users (id, full_name, email, password_hash, is_verified, role, created_at) VALUES 
(1, 'System Administrator', 'admin@gym.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 1, 'admin', NOW());

-- Insert sample membership plans
INSERT IGNORE INTO membership_plans (id, name, description, duration_months, price, sessions_per_week, status) VALUES 
(1, 'Basic Monthly', 'Access to gym facilities and basic equipment', 1, 29.99, 3, 'active'),
(2, 'Premium Monthly', 'Full access including classes and personal training', 1, 49.99, 5, 'active'),
(3, 'Annual Basic', 'Basic membership with annual discount', 12, 299.99, 3, 'active'),
(4, 'Annual Premium', 'Premium membership with annual discount', 12, 499.99, 5, 'active');

-- Insert sample gym tips
INSERT IGNORE INTO gym_tips (id, title, category, target_goal, summary, content, status, created_by) VALUES 
(1, 'Proper Warm-up Techniques', 'Exercise', 'General Fitness', 'Learn the importance of warming up before workouts', 'A proper warm-up is essential for preventing injuries and improving performance...', 'published', 1),
(2, 'Nutrition for Muscle Building', 'Nutrition', 'Muscle Building', 'Essential nutrition tips for building lean muscle mass', 'Building muscle requires proper nutrition alongside consistent training...', 'published', 1);
-- =====================================================
-- INDEXES AND CONSTRAINTS SUMMARY
-- =====================================================

-- Additional useful indexes for performance
CREATE INDEX IF NOT EXISTS idx_users_created_at ON users(created_at);
CREATE INDEX IF NOT EXISTS idx_memberships_dates ON memberships(start_date, end_date, status);
CREATE INDEX IF NOT EXISTS idx_payments_date_status ON payments(payment_date, status);
CREATE INDEX IF NOT EXISTS idx_class_schedules_datetime ON class_schedules(class_date, start_time);
CREATE INDEX IF NOT EXISTS idx_attendance_datetime ON attendance(user_id, check_in_time);

-- =====================================================
-- VIEWS FOR COMMON QUERIES (OPTIONAL)
-- =====================================================

-- Active memberships view
CREATE OR REPLACE VIEW active_memberships AS
SELECT 
    m.id,
    m.user_id,
    u.full_name,
    u.email,
    m.plan_name,
    m.start_date,
    m.end_date,
    m.status,
    m.amount,
    m.payment_status
FROM memberships m
JOIN users u ON m.user_id = u.id
WHERE m.status = 'active' AND (m.end_date IS NULL OR m.end_date >= CURDATE());

-- User dashboard summary view
CREATE OR REPLACE VIEW user_dashboard_summary AS
SELECT 
    u.id as user_id,
    u.full_name,
    u.email,
    COUNT(DISTINCT m.id) as active_memberships,
    COUNT(DISTINCT cb.id) as class_bookings,
    COUNT(DISTINCT a.id) as attendance_count,
    COUNT(DISTINCT g.id) as active_goals,
    MAX(a.check_in_time) as last_visit
FROM users u
LEFT JOIN memberships m ON u.id = m.user_id AND m.status = 'active'
LEFT JOIN class_bookings cb ON u.id = cb.user_id AND cb.booking_status = 'active'
LEFT JOIN attendance a ON u.id = a.user_id
LEFT JOIN goals g ON u.id = g.user_id AND g.status = 'active'
WHERE u.role = 'user'
GROUP BY u.id, u.full_name, u.email;

-- =====================================================
-- TRIGGERS FOR AUTOMATIC UPDATES (OPTIONAL)
-- =====================================================

-- Update membership status based on end date
DELIMITER //
CREATE TRIGGER IF NOT EXISTS update_membership_status 
BEFORE UPDATE ON memberships
FOR EACH ROW
BEGIN
    IF NEW.end_date IS NOT NULL AND NEW.end_date < CURDATE() AND NEW.status = 'active' THEN
        SET NEW.status = 'expired';
    END IF;
END//
DELIMITER ;

-- Calculate attendance duration automatically
DELIMITER //
CREATE TRIGGER IF NOT EXISTS calculate_attendance_duration 
BEFORE UPDATE ON attendance
FOR EACH ROW
BEGIN
    IF NEW.check_out_time IS NOT NULL AND OLD.check_out_time IS NULL THEN
        SET NEW.duration_minutes = TIMESTAMPDIFF(MINUTE, NEW.check_in_time, NEW.check_out_time);
    END IF;
END//
DELIMITER ;

-- =====================================================
-- COMPLETION MESSAGE
-- =====================================================

SELECT 'Database schema created successfully!' as message;
SELECT 'Tables created:' as info;
SELECT TABLE_NAME as tables FROM INFORMATION_SCHEMA.TABLES 
WHERE TABLE_SCHEMA = 'gym_secure_auth' 
ORDER BY TABLE_NAME;

-- Attendance tracking
CREATE TABLE IF NOT EXISTS attendance (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    booking_id INT DEFAULT NULL,
    schedule_id INT DEFAULT NULL,
    check_in_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    check_out_time TIMESTAMP NULL,
    status ENUM('present','absent','late') DEFAULT 'present',
    notes TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_attendance_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_attendance_booking FOREIGN KEY (booking_id) REFERENCES class_bookings(id) ON DELETE SET NULL,
    CONSTRAINT fk_attendance_schedule FOREIGN KEY (schedule_id) REFERENCES class_schedules(id) ON DELETE SET NULL,
    INDEX idx_user_attendance (user_id),
    INDEX idx_booking_attendance (booking_id),
    INDEX idx_schedule_attendance (schedule_id),
    INDEX idx_checkin_time (check_in_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;