-- =============================================================================
-- MySQL Initialization Script for Rafly Helm
-- =============================================================================

-- Create n8n database (optional - if using MySQL for n8n)
CREATE DATABASE IF NOT EXISTS n8n CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'n8n'@'%' IDENTIFIED BY 'n8n_secret';
GRANT ALL PRIVILEGES ON n8n.* TO 'n8n'@'%';

-- Flush privileges
FLUSH PRIVILEGES;

-- Note: raflyhelm database and user already created by docker-compose environment variables
