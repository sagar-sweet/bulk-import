-- Create database and user for the Bulk Product Import application
-- Run these commands as a MySQL administrative user (e.g. root)

CREATE DATABASE bulk_new CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'bulk_user'@'localhost' IDENTIFIED BY 'secure_password';
GRANT ALL PRIVILEGES ON bulk_new.* TO 'bulk_user'@'localhost';
FLUSH PRIVILEGES;

-- NOTE: Replace 'secure_password' and host as appropriate for your environment.