<?php
date_default_timezone_set('Asia/Manila');
const DB_HOST = '127.0.0.1', DB_PORT = 3307, DB_NAME = 'bella_vista', DB_USER = 'root', DB_PASS = '';
// Business rules from the hotel specification
const TYPES = [
  'std'  => ['name' => 'Standard Room', 'rate' => 3500,  'max' => 3,  'free' => 2,  'fee' => 1000],
  'fam'  => ['name' => 'Family Room',   'rate' => 6000,  'max' => 5,  'free' => 5,  'fee' => 0],
  'hall' => ['name' => 'Event Hall',    'rate' => 15000, 'max' => 40, 'free' => 30, 'fee' => 500],
];
function db() {
  static $p;
  if (!$p) $p = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
  return $p;
}
function ensure_admin_roles() {
  $pdo = db();
  if (!$pdo->query("SHOW COLUMNS FROM admins LIKE 'role'")->fetch()) {
    try {
      $pdo->exec("ALTER TABLE admins ADD COLUMN role ENUM('admin','staff') NOT NULL DEFAULT 'staff'");
    } catch (PDOException $e) {
      if (!$pdo->query("SHOW COLUMNS FROM admins LIKE 'role'")->fetch()) throw $e;
    }
  }
}
function ensure_booking_payment_fields() {
  $pdo = db();
  if (!$pdo->query("SHOW COLUMNS FROM reservations LIKE 'payment_status'")->fetch()) {
    try {
      $pdo->exec("ALTER TABLE reservations ADD COLUMN payment_status ENUM('Unpaid','Submitted','Paid') NOT NULL DEFAULT 'Unpaid'");
    } catch (PDOException $e) {
      if (!$pdo->query("SHOW COLUMNS FROM reservations LIKE 'payment_status'")->fetch()) throw $e;
    }
  }
  if (!$pdo->query("SHOW COLUMNS FROM reservations LIKE 'payment_reference'")->fetch()) {
    try {
      $pdo->exec('ALTER TABLE reservations ADD COLUMN payment_reference VARCHAR(80) DEFAULT NULL');
    } catch (PDOException $e) {
      if (!$pdo->query("SHOW COLUMNS FROM reservations LIKE 'payment_reference'")->fetch()) throw $e;
    }
  }
  if (!$pdo->query("SHOW COLUMNS FROM reservations LIKE 'refund_status'")->fetch()) {
    try {
      $pdo->exec("ALTER TABLE reservations ADD COLUMN refund_status ENUM('Not Requested','Requested','Not Eligible','Refunded') NOT NULL DEFAULT 'Not Requested'");
    } catch (PDOException $e) {
      if (!$pdo->query("SHOW COLUMNS FROM reservations LIKE 'refund_status'")->fetch()) throw $e;
    }
  }
}
function ensure_room_management_fields() {
  static $ready = false;
  if ($ready) return;
  $pdo = db();
  foreach ([
    'status' => "ALTER TABLE rooms ADD COLUMN status ENUM('Available','Maintenance','Renovation','Closed') NOT NULL DEFAULT 'Available'",
    'beds' => 'ALTER TABLE rooms ADD COLUMN beds TINYINT UNSIGNED DEFAULT NULL',
    'amenities' => 'ALTER TABLE rooms ADD COLUMN amenities TEXT DEFAULT NULL',
  ] as $column => $sql) {
    if (!$pdo->query("SHOW COLUMNS FROM rooms LIKE '$column'")->fetch()) {
      try {
        $pdo->exec($sql);
      } catch (PDOException $e) {
        if (!$pdo->query("SHOW COLUMNS FROM rooms LIKE '$column'")->fetch()) throw $e;
      }
    }
  }
  $status = $pdo->query("SHOW COLUMNS FROM rooms LIKE 'status'")->fetch();
  if ($status && strpos($status['Type'], "'Renovation'") === false) {
    $pdo->exec("ALTER TABLE rooms MODIFY status ENUM('Available','Maintenance','Renovation','Closed') NOT NULL DEFAULT 'Available'");
  }
  $ready = true;
}
function ensure_room_date_blocks() {
  static $ready = false;
  if ($ready) return;
  db()->exec("CREATE TABLE IF NOT EXISTS room_date_blocks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_id INT NOT NULL,
    block_from DATE NOT NULL,
    block_until DATE NOT NULL,
    reason VARCHAR(200) NOT NULL DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE,
    INDEX room_block_dates (room_id, block_from, block_until)
  )");
  $ready = true;
}
function ensure_guest_name_fields() {
  $pdo = db();
  foreach ([
    'first_name' => "ALTER TABLE guest_accounts ADD COLUMN first_name VARCHAR(60) NOT NULL DEFAULT ''",
    'middle_name' => "ALTER TABLE guest_accounts ADD COLUMN middle_name VARCHAR(60) NOT NULL DEFAULT ''",
    'last_name' => "ALTER TABLE guest_accounts ADD COLUMN last_name VARCHAR(60) NOT NULL DEFAULT ''",
  ] as $column => $sql) {
    if (!$pdo->query("SHOW COLUMNS FROM guest_accounts LIKE '$column'")->fetch()) {
      $pdo->exec($sql);
    }
  }
  $rows = $pdo->query("SELECT id,name FROM guest_accounts WHERE first_name='' OR last_name=''")->fetchAll();
  $update = $pdo->prepare('UPDATE guest_accounts SET first_name=?,middle_name=?,last_name=? WHERE id=?');
  foreach ($rows as $row) {
    $parts = preg_split('/\s+/', trim((string)$row['name'])) ?: [];
    $first = array_shift($parts) ?: '';
    $last = count($parts) ? array_pop($parts) : '';
    $middle = implode(' ', $parts);
    $update->execute([$first, $middle, $last, (int)$row['id']]);
  }
}
function ensure_guest_username_field() {
  static $ready = false;
  if ($ready) return;
  $pdo = db();
  if (!$pdo->query("SHOW COLUMNS FROM guest_accounts LIKE 'username'")->fetch()) {
    $pdo->exec('ALTER TABLE guest_accounts ADD COLUMN username VARCHAR(50) NULL');
  }
  if (!$pdo->query("SHOW INDEX FROM guest_accounts WHERE Key_name = 'guest_username_unique'")->fetch()) {
    $pdo->exec('ALTER TABLE guest_accounts ADD UNIQUE KEY guest_username_unique (username)');
  }
  $rows = $pdo->query("SELECT id,email FROM guest_accounts WHERE username IS NULL OR username='' ORDER BY id")->fetchAll();
  $update = $pdo->prepare('UPDATE guest_accounts SET username=? WHERE id=?');
  foreach ($rows as $row) {
    $emailPrefix = strtolower((string)strstr((string)$row['email'], '@', true));
    $base = preg_replace('/[^a-z0-9._-]/', '', $emailPrefix) ?: 'guest';
    if (strlen($base) < 3) $base = 'guest';
    $suffix = '_' . (int)$row['id'];
    $username = substr($base, 0, 50 - strlen($suffix)) . $suffix;
    $update->execute([$username, (int)$row['id']]);
  }
  $column = $pdo->query("SHOW COLUMNS FROM guest_accounts LIKE 'username'")->fetch();
  if ($column && $column['Null'] === 'YES') {
    $pdo->exec('ALTER TABLE guest_accounts MODIFY username VARCHAR(50) NOT NULL');
  }
  $ready = true;
}
function ensure_reservation_email_length() {
  $column = db()->query("SHOW COLUMNS FROM reservations LIKE 'email'")->fetch();
  if ($column && preg_match('/^varchar\((\d+)\)$/i', (string)$column['Type'], $matches) && (int)$matches[1] < 190) {
    db()->exec('ALTER TABLE reservations MODIFY email VARCHAR(190) NOT NULL');
  }
}
function ensure_site_settings() {
  db()->exec("CREATE TABLE IF NOT EXISTS site_settings (
    setting_key VARCHAR(80) PRIMARY KEY,
    setting_value TEXT NOT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
  )");
  db()->exec("INSERT IGNORE INTO site_settings (setting_key,setting_value) VALUES
    ('booking_login_required','1'),
    ('hero_title','Find your quiet escape at Bella Vista.'),
    ('hero_text','Unwind in a peaceful mountain retreat with warm Filipino hospitality, cozy rooms, and space to celebrate life''s special moments.'),
    ('about_title','A quiet retreat with warm Filipino hospitality'),
    ('about_text','Bella Vista sits at the scenic foothills of the mountains. It is a tranquil, elegant and exclusive place for families, tourists and corporate clients who want to slow down.'),
    ('cancellation_policy','Cancel at least 3 days before check-in to request a refund of the downpayment. Cancellations less than 3 days before check-in are non-refundable. Eligible refunds are sent manually by the hotel through GCash after payment verification.')");
}
function booking_cancellation_refund_status($checkIn, $paymentStatus) {
  if (!in_array($paymentStatus, ['Paid', 'Submitted'], true)) return 'Not Requested';
  $today = new DateTimeImmutable(date('Y-m-d'));
  $checkInDate = new DateTimeImmutable($checkIn);
  if ($checkInDate < $today) return 'Not Eligible';
  return $today->diff($checkInDate)->days >= 3 ? 'Requested' : 'Not Eligible';
}
