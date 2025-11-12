CREATE DATABASE IF NOT EXISTS sales_tracker;
USE sales_tracker;

-- Users table
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    mobile VARCHAR(15),
    password VARCHAR(255) NOT NULL,
    role ENUM('salesperson', 'admin') DEFAULT 'salesperson',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Attendance table
CREATE TABLE attendance (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    check_in DATETIME NOT NULL,
    check_out DATETIME,
    location VARCHAR(255),
    selfie_image VARCHAR(255),
    date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id)
);

-- Interactions table
CREATE TABLE interactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    client_name VARCHAR(100) NOT NULL,
    contact_number VARCHAR(15),
    type ENUM('visit', 'call') NOT NULL,
    location VARCHAR(255),
    notes TEXT,
    requirements TEXT,
    image VARCHAR(255),
    follow_up_date DATE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id)
);

-- Add approval/status fields expected by admin.php (idempotent)
ALTER TABLE interactions
    ADD COLUMN IF NOT EXISTS status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending' AFTER type,
    ADD COLUMN IF NOT EXISTS approved_by INT NULL AFTER status,
    ADD COLUMN IF NOT EXISTS approved_at DATETIME NULL AFTER approved_by,
    ADD COLUMN IF NOT EXISTS rejection_reason TEXT NULL AFTER approved_at,
    ADD CONSTRAINT IF NOT EXISTS fk_interactions_approved_by FOREIGN KEY (approved_by) REFERENCES users(id);

-- Lead targets table (used by admin.php Targets tab)
CREATE TABLE IF NOT EXISTS lead_targets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    daily_target INT NOT NULL,
    monthly_target INT NOT NULL,
    effective_date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_lead_targets_user FOREIGN KEY (user_id) REFERENCES users(id),
    UNIQUE KEY uq_lead_targets_user (user_id)
);

-- Commission rules table (history of rule changes)
CREATE TABLE IF NOT EXISTS commission_rules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    description VARCHAR(255),
    base_target INT NOT NULL,
    commission_per_extra DECIMAL(10,2) NOT NULL,
    effective_date DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Seed a default commission rule if table is empty
INSERT INTO commission_rules (name, description, base_target, commission_per_extra, effective_date)
SELECT 'Standard Commission Rule', 'Default rule: 3 clients/day, ₹50 per extra client', 3, 50.00, CURDATE()
WHERE NOT EXISTS (SELECT 1 FROM commission_rules);

-- Commission earnings table (generated on approvals beyond base target)
CREATE TABLE IF NOT EXISTS commission_earnings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    interaction_id INT NOT NULL,
    commission_amount DECIMAL(10,2) NOT NULL,
    commission_date DATE NOT NULL,
    status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
    approved_by INT NULL,
    approved_at DATETIME NULL,
    notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_commission_user FOREIGN KEY (user_id) REFERENCES users(id),
    CONSTRAINT fk_commission_interaction FOREIGN KEY (interaction_id) REFERENCES interactions(id),
    CONSTRAINT fk_commission_approved_by FOREIGN KEY (approved_by) REFERENCES users(id),
    INDEX idx_commission_user_date (user_id, commission_date)
);

-- Interaction comments table
CREATE TABLE IF NOT EXISTS interaction_comments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    interaction_id INT NOT NULL,
    user_id INT NOT NULL,
    comment TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_comment_interaction FOREIGN KEY (interaction_id) REFERENCES interactions(id),
    CONSTRAINT fk_comment_user FOREIGN KEY (user_id) REFERENCES users(id),
    INDEX idx_comment_interaction (interaction_id)
);

-- Insert sample data
INSERT INTO users (name, email, password, role) VALUES 
('John Salesperson', 'john@sales.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'salesperson'),
('Admin User', 'admin@tracker.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin');

-- Password for both users: password

-- Add user management fields to users table
ALTER TABLE users 
ADD COLUMN IF NOT EXISTS status ENUM('active', 'inactive', 'suspended') DEFAULT 'active',
ADD COLUMN IF NOT EXISTS profile_image VARCHAR(255) NULL,
ADD COLUMN IF NOT EXISTS last_login DATETIME NULL,
ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

-- Create user_activity_log table for tracking user actions
CREATE TABLE IF NOT EXISTS user_activity_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    activity_type VARCHAR(50) NOT NULL,
    description TEXT NOT NULL,
    ip_address VARCHAR(45),
    user_agent TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    INDEX idx_user_activity (user_id, created_at)
);