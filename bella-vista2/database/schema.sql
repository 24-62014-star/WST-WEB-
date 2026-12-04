CREATE DATABASE IF NOT EXISTS bella_vista CHARACTER SET utf8mb4;
USE bella_vista;
CREATE TABLE rooms (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(20) NOT NULL UNIQUE,
  type ENUM('std','fam','hall') NOT NULL,
  status ENUM('Available','Maintenance','Renovation','Closed') NOT NULL DEFAULT 'Available',
  beds TINYINT UNSIGNED DEFAULT NULL,
  amenities TEXT DEFAULT NULL
);
CREATE TABLE room_date_blocks (
  id INT AUTO_INCREMENT PRIMARY KEY,
  room_id INT NOT NULL,
  block_from DATE NOT NULL,
  block_until DATE NOT NULL,
  reason VARCHAR(200) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE,
  INDEX room_block_dates (room_id, block_from, block_until)
);
CREATE TABLE reservations (
  id INT AUTO_INCREMENT PRIMARY KEY, ref VARCHAR(20) NOT NULL UNIQUE, room_id INT NOT NULL,
  name VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL, phone VARCHAR(30) DEFAULT '',
  check_in DATE NOT NULL, check_out DATE NOT NULL, guests INT NOT NULL,
  total INT NOT NULL, deposit INT NOT NULL,
  payment_status ENUM('Unpaid','Submitted','Paid') NOT NULL DEFAULT 'Unpaid',
  payment_reference VARCHAR(80) DEFAULT NULL,
  refund_status ENUM('Not Requested','Requested','Not Eligible','Refunded') NOT NULL DEFAULT 'Not Requested',
  status ENUM('Pending','Confirmed','Cancelled','Completed') DEFAULT 'Pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (room_id) REFERENCES rooms(id));
CREATE TABLE admins (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) UNIQUE NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','staff') NOT NULL DEFAULT 'staff'
);
CREATE TABLE guest_accounts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL,
  name VARCHAR(120) NOT NULL,
  first_name VARCHAR(60) NOT NULL DEFAULT '',
  middle_name VARCHAR(60) NOT NULL DEFAULT '',
  last_name VARCHAR(60) NOT NULL DEFAULT '',
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY guest_username_unique (username)
);
CREATE TABLE site_settings (
  setting_key VARCHAR(80) PRIMARY KEY,
  setting_value TEXT NOT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
INSERT IGNORE INTO site_settings (setting_key,setting_value) VALUES
  ('booking_login_required','1'),
  ('hero_title','Find your quiet escape at Bella Vista.'),
  ('hero_text','Unwind in a peaceful mountain retreat with warm Filipino hospitality, cozy rooms, and space to celebrate life''s special moments.'),
  ('about_title','A quiet retreat with warm Filipino hospitality'),
  ('about_text','Bella Vista sits at the scenic foothills of the mountains. It is a tranquil, elegant and exclusive place for families, tourists and corporate clients who want to slow down.'),
  ('cancellation_policy','Cancel at least 3 days before check-in to request a refund of the downpayment. Cancellations less than 3 days before check-in are non-refundable. Eligible refunds are sent manually by the hotel through GCash after payment verification.');
INSERT INTO rooms (code,type) VALUES ('Room A','std'),('Room B','std'),('Room C','std'),('FR1','fam'),('FR2','fam'),('FR3','fam'),('Event Hall','hall');
CREATE TABLE theme_settings (
  id TINYINT PRIMARY KEY,
  primary_color VARCHAR(7) NOT NULL DEFAULT '#33604C',
  accent_color VARCHAR(7) NOT NULL DEFAULT '#B26144',
  background_color VARCHAR(7) NOT NULL DEFAULT '#F4EDDD',
  text_color VARCHAR(7) NOT NULL DEFAULT '#262722',
  heading_font VARCHAR(40) NOT NULL DEFAULT 'Playfair Display',
  body_font VARCHAR(40) NOT NULL DEFAULT 'Lato',
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
INSERT INTO theme_settings (id) VALUES (1);
CREATE TABLE chat_sessions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  guest_key VARCHAR(64) NOT NULL UNIQUE,
  guest_name VARCHAR(120) DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
CREATE TABLE chat_messages (
  id INT AUTO_INCREMENT PRIMARY KEY,
  session_id INT NOT NULL,
  sender ENUM('guest','staff') NOT NULL,
  message TEXT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (session_id) REFERENCES chat_sessions(id)
);
