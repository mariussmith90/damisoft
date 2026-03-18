-- Create database
CREATE DATABASE IF NOT EXISTS damisoft DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE damisoft;

-- Users table
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    first_name VARCHAR(50) NOT NULL,
    last_name VARCHAR(50) NOT NULL,
    role ENUM('admin', 'user', 'operator') NOT NULL DEFAULT 'user',
    profile_image VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Clients table
CREATE TABLE IF NOT EXISTS clients (
    id INT AUTO_INCREMENT PRIMARY KEY,
    type ENUM('individual', 'company') NOT NULL,
    name VARCHAR(100) NOT NULL,
    first_name VARCHAR(50) DEFAULT NULL,
    last_name VARCHAR(50) DEFAULT NULL,
    representative VARCHAR(100) DEFAULT NULL,
    phone VARCHAR(20) NOT NULL,
    email VARCHAR(100) DEFAULT NULL,
    cui VARCHAR(20) DEFAULT NULL,
    address TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Materials table
CREATE TABLE IF NOT EXISTS materials (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    unit VARCHAR(10) NOT NULL,
    quantity DECIMAL(10,2) NOT NULL DEFAULT 0,
    price DECIMAL(10,2) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Worksheets table
CREATE TABLE IF NOT EXISTS worksheets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    client_id INT NOT NULL,
    description TEXT NOT NULL,
    responsible_id INT NOT NULL,
    status ENUM('new', 'in_progress', 'completed') NOT NULL DEFAULT 'new',
    total_price DECIMAL(10,2) NOT NULL DEFAULT 0,
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    completed_at TIMESTAMP NULL DEFAULT NULL,
    FOREIGN KEY (client_id) REFERENCES clients(id),
    FOREIGN KEY (responsible_id) REFERENCES users(id),
    FOREIGN KEY (created_by) REFERENCES users(id)
);

-- Worksheet products table
CREATE TABLE IF NOT EXISTS worksheet_products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    worksheet_id INT NOT NULL,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    price DECIMAL(10,2) NOT NULL,
    quantity INT NOT NULL DEFAULT 1,
    FOREIGN KEY (worksheet_id) REFERENCES worksheets(id) ON DELETE CASCADE
);

-- Worksheet materials table
CREATE TABLE IF NOT EXISTS worksheet_materials (
    id INT AUTO_INCREMENT PRIMARY KEY,
    worksheet_id INT NOT NULL,
    material_id INT NOT NULL,
    quantity DECIMAL(10,2) NOT NULL,
    FOREIGN KEY (worksheet_id) REFERENCES worksheets(id) ON DELETE CASCADE,
    FOREIGN KEY (material_id) REFERENCES materials(id)
);

-- Worksheet images table
CREATE TABLE IF NOT EXISTS worksheet_images (
    id INT AUTO_INCREMENT PRIMARY KEY,
    worksheet_id INT NOT NULL,
    filename VARCHAR(255) NOT NULL,
    description TEXT,
    uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (worksheet_id) REFERENCES worksheets(id) ON DELETE CASCADE
);

-- Activity log table
CREATE TABLE IF NOT EXISTS activity_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    action TEXT NOT NULL,
    timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id)
);

-- Insert default admin user (username: admin, password: admin123)
-- Hash generat cu password_hash() pentru "admin123"
INSERT INTO users (username, password, first_name, last_name, role) 
VALUES ('admin', '$2y$10$rRN9aBRF1BxZ1hQvx9YK1.ywgUPMU7hQUQoSCLy1HGjxmFxcF.Iva', 'Administrator', 'Sistem', 'admin');

-- Insert some sample data
INSERT INTO clients (type, name, first_name, last_name, phone, email, address) 
VALUES ('individual', 'Ion Popescu', 'Ion', 'Popescu', '0722123456', 'ion.popescu@example.com', 'Str. Exemplu nr. 1, București');

INSERT INTO clients (type, name, representative, phone, email, cui, address) 
VALUES ('company', 'SC Example SRL', 'Maria Ionescu', '0733123456', 'contact@example.com', 'RO12345678', 'Str. Exemplu nr. 10, București');

INSERT INTO materials (name, description, unit, quantity, price) 
VALUES ('Autocolant PVC', 'Autocolant PVC lucios pentru exterior', 'm2', 50.00, 35.00);

INSERT INTO materials (name, description, unit, quantity, price) 
VALUES ('Carton', 'Carton alb 300g', 'm2', 100.00, 15.00);

INSERT INTO materials (name, description, unit, quantity, price) 
VALUES ('Cerneală CMYK', 'Set cerneală pentru imprimantă', 'set', 10.00, 200.00);
