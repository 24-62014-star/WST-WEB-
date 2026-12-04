<?php
require 'config.php';
$a = $_GET['action'] ?? '';
if (in_array($a, ['account', 'login', 'signup', 'logout', 'book', 'my_bookings', 'cancel_booking', 'request_refund_review', 'submit_payment', 'change_password', 'update_guest_profile', 'chat'], true)) {
  session_name('bv_guest');
  session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'path' => '/',
  ]);
  session_start();
}
header('Content-Type: application/json');
header('Cache-Control: no-store');

function out($d, $c = 200) { http_response_code($c); echo json_encode($d); exit; }

function ensure_guest_accounts() {
  db()->exec("CREATE TABLE IF NOT EXISTS guest_accounts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY guest_username_unique (username)
  )");
  ensure_guest_username_field();
}
function guest_csrf_token() {
  if (empty($_SESSION['guest_csrf'])) $_SESSION['guest_csrf'] = bin2hex(random_bytes(32));
  return $_SESSION['guest_csrf'];
}
function verify_guest_csrf() {
  $expected = $_SESSION['guest_csrf'] ?? '';
  $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
  if ($expected === '' || !hash_equals($expected, $provided)) out(['error' => 'Your session expired. Refresh and try again.'], 403);
}
function guest_account_response() {
  $guest = $_SESSION['guest'] ?? null;
  if ($guest && (!isset($guest['username']) || !array_key_exists('first_name', $guest))) {
    ensure_guest_accounts();
    ensure_guest_name_fields();
    $s = db()->prepare('SELECT id,username,name,first_name,middle_name,last_name,email FROM guest_accounts WHERE id=?');
    $s->execute([(int)$guest['id']]);
    $profile = $s->fetch();
    if ($profile) {
      $_SESSION['guest'] = $profile;
      $guest = $profile;
    }
  }
  return ['user' => $guest ? [
    'username' => $guest['username'],
    'name' => $guest['name'],
    'first_name' => $guest['first_name'],
    'middle_name' => $guest['middle_name'],
    'last_name' => $guest['last_name'],
    'email' => $guest['email'],
  ] : null, 'csrf' => guest_csrf_token()];
}
function update_guest_chat_identity($pdo, $oldEmail, $newEmail, $name) {
  if (!$pdo->query("SHOW TABLES LIKE 'chat_sessions'")->fetchColumn()) return;
  $oldKey = 'guest_' . substr(bin2hex((string)$oldEmail), 0, 48);
  $newKey = 'guest_' . substr(bin2hex((string)$newEmail), 0, 48);
  $find = $pdo->prepare('SELECT id FROM chat_sessions WHERE guest_key=?');
  $find->execute([$oldKey]);
  $oldSession = $find->fetch();
  $sessionId = $oldSession ? (int)$oldSession['id'] : 0;
  if ($oldKey !== $newKey && $oldSession) {
    $find->execute([$newKey]);
    $newSession = $find->fetch();
    if ($newSession) {
      if ($pdo->query("SHOW TABLES LIKE 'chat_messages'")->fetchColumn()) {
        $pdo->prepare('UPDATE chat_messages SET session_id=? WHERE session_id=?')
          ->execute([(int)$newSession['id'], $sessionId]);
      }
      $pdo->prepare('DELETE FROM chat_sessions WHERE id=?')->execute([$sessionId]);
      $sessionId = (int)$newSession['id'];
    } else {
      $pdo->prepare('UPDATE chat_sessions SET guest_key=? WHERE id=?')->execute([$newKey, $sessionId]);
    }
  } elseif (!$oldSession) {
    $find->execute([$newKey]);
    $newSession = $find->fetch();
    $sessionId = $newSession ? (int)$newSession['id'] : 0;
  }
  if ($sessionId) {
    $pdo->prepare('UPDATE chat_sessions SET guest_name=? WHERE id=?')
      ->execute([mb_substr((string)$name, 0, 120), $sessionId]);
  }
}
function calc($t, $g, $n) {
  $c = TYPES[$t]; $extra = max(0, $g - $c['free']) * $c['fee'];
  $total = ($c['rate'] + $extra) * $n;
  return ['nights' => $n, 'extra' => $extra, 'total' => $total, 'deposit' => (int)ceil($total / 2)];
}
function check($d) {
  $t = $d['type'] ?? '';
  if (!isset(TYPES[$t])) out(['error' => 'Unknown room type.'], 422);
  $in = $d['check_in'] ?? ''; $o = $d['check_out'] ?? ''; $g = (int)($d['guests'] ?? 0);
  $ok = fn($s) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) && strtotime($s);
  if (!$ok($in) || !$ok($o)) out(['error' => 'Choose valid dates.'], 422);
  if ($in < date('Y-m-d')) out(['error' => 'Check-in cannot be in the past.'], 422);
  $n = (int)round((strtotime($o) - strtotime($in)) / 86400);
  if ($n < 1) out(['error' => 'Check-out must be after check-in (2:00 PM in, 12:00 NN out).'], 422);
  if ($g < 1 || $g > TYPES[$t]['max']) out(['error' => TYPES[$t]['name'] . ' fits 1 to ' . TYPES[$t]['max'] . ' guests.'], 422);
  return [$t, $in, $o, $g, $n];
}
function free_room($t, $in, $o) {
  ensure_room_management_fields();
  ensure_room_date_blocks();
  $s = db()->prepare("SELECT r.id, r.code FROM rooms r
    WHERE r.type = ? AND r.status='Available'
      AND r.id NOT IN (SELECT room_id FROM reservations WHERE status <> 'Cancelled' AND check_in < ? AND check_out > ?)
      AND NOT EXISTS (SELECT 1 FROM room_date_blocks b WHERE b.room_id = r.id AND b.block_from < ? AND b.block_until >= ?)
    LIMIT 1");
  $s->execute([$t, $o, $in, $o, $in]);
  return $s->fetch();
}

$body = json_decode(file_get_contents('php://input'), true) ?: [];
try {
  switch ($a) {
    case 'account':
      if ($_SERVER['REQUEST_METHOD'] !== 'GET') out(['error' => 'Method not allowed.'], 405);
      out(guest_account_response());

    case 'my_bookings':
      if ($_SERVER['REQUEST_METHOD'] !== 'GET') out(['error' => 'Method not allowed.'], 405);
      $guest = $_SESSION['guest'] ?? null;
      if (!$guest) out(['error' => 'Sign in to view your bookings.'], 401);
      ensure_booking_payment_fields();
      $s = db()->prepare('SELECT reservations.id, reservations.ref, rooms.code AS room, reservations.check_in, reservations.check_out,
          reservations.guests, reservations.total, reservations.deposit, reservations.status, reservations.payment_status,
          reservations.payment_reference, reservations.refund_status, reservations.created_at
        FROM reservations
        INNER JOIN rooms ON rooms.id = reservations.room_id
        WHERE reservations.email = ?
        ORDER BY reservations.created_at DESC, reservations.id DESC');
      $s->execute([$guest['email']]);
      out(['bookings' => $s->fetchAll()]);

    case 'cancel_booking':
      if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(['error' => 'Method not allowed.'], 405);
      verify_guest_csrf();
      $guest = $_SESSION['guest'] ?? null;
      if (!$guest) out(['error' => 'Sign in to cancel a booking.'], 401);
      ensure_booking_payment_fields();
      $bookingId = (int)($body['id'] ?? 0);
      if ($bookingId < 1) out(['error' => 'Invalid booking.'], 422);
      $s = db()->prepare("SELECT id, status, check_in, deposit, payment_status FROM reservations WHERE id=? AND email=?");
      $s->execute([$bookingId, $guest['email']]);
      $booking = $s->fetch();
      if (!$booking) out(['error' => 'Booking not found.'], 404);
      if (!in_array($booking['status'], ['Pending', 'Confirmed', 'Completed'], true)) {
        out(['error' => 'This booking can no longer be cancelled.'], 422);
      }
      if ($booking['check_in'] < date('Y-m-d')) out(['error' => 'Bookings that have already started can no longer be cancelled.'], 422);
      $refundStatus = booking_cancellation_refund_status($booking['check_in'], $booking['payment_status']);
      $update = db()->prepare("UPDATE reservations SET status='Cancelled', refund_status=?
        WHERE id=? AND email=? AND status IN ('Pending','Confirmed','Completed')");
      $update->execute([$refundStatus, $bookingId, $guest['email']]);
      if ($update->rowCount() !== 1) out(['error' => 'This booking was updated by someone else. Refresh your bookings and try again.'], 409);
      out(['ok' => true, 'refund_status' => $refundStatus, 'refund_amount' => $refundStatus === 'Requested' ? (int)$booking['deposit'] : 0]);

    case 'request_refund_review':
      if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(['error' => 'Method not allowed.'], 405);
      verify_guest_csrf();
      $guest = $_SESSION['guest'] ?? null;
      if (!$guest) out(['error' => 'Sign in to request a refund review.'], 401);
      ensure_booking_payment_fields();
      $bookingId = (int)($body['id'] ?? 0);
      if ($bookingId < 1) out(['error' => 'Invalid booking.'], 422);
      $statement = db()->prepare("UPDATE reservations SET refund_status='Requested'
        WHERE id=? AND email=? AND status='Cancelled' AND payment_status IN ('Paid','Submitted') AND refund_status='Not Requested'");
      $statement->execute([$bookingId, $guest['email']]);
      if ($statement->rowCount() !== 1) out(['error' => 'This booking cannot request a refund review. Refresh your bookings and try again.'], 422);
      out(['ok' => true]);

    case 'submit_payment':
      if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(['error' => 'Method not allowed.'], 405);
      verify_guest_csrf();
      $guest = $_SESSION['guest'] ?? null;
      if (!$guest) out(['error' => 'Sign in to submit a payment.'], 401);
      $bookingId = (int)($body['id'] ?? 0);
      $reference = trim((string)($body['reference'] ?? ''));
      if ($bookingId < 1) out(['error' => 'Invalid booking.'], 422);
      if (!preg_match('/^\d{13,20}$/', $reference)) out(['error' => 'Enter a valid GCash transaction reference containing 13 to 20 digits only.'], 422);
      ensure_booking_payment_fields();
      $s = db()->prepare('SELECT id, status, payment_status FROM reservations WHERE id=? AND email=?');
      $s->execute([$bookingId, $guest['email']]);
      $booking = $s->fetch();
      if (!$booking) out(['error' => 'Booking not found.'], 404);
      if (!in_array($booking['status'], ['Pending', 'Confirmed'], true) || $booking['payment_status'] !== 'Unpaid') {
        out(['error' => 'This booking is not awaiting a GCash payment.'], 422);
      }
      db()->prepare("UPDATE reservations SET payment_status='Submitted', payment_reference=? WHERE id=? AND email=? AND payment_status='Unpaid' AND status IN ('Pending','Confirmed')")
        ->execute([$reference, $bookingId, $guest['email']]);
      out(['ok' => true]);

    case 'signup':
      if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(['error' => 'Method not allowed.'], 405);
      verify_guest_csrf();
      $username = trim((string)($body['username'] ?? ''));
      ensure_guest_accounts();
      ensure_guest_name_fields();
      $firstName = trim((string)($body['first_name'] ?? ''));
      $middleName = trim((string)($body['middle_name'] ?? ''));
      $lastName = trim((string)($body['last_name'] ?? ''));
      $name = trim(implode(' ', array_filter([$firstName, $middleName, $lastName])));
      $email = strtolower(trim((string)($body['email'] ?? '')));
      $password = (string)($body['password'] ?? '');
      $confirmPassword = (string)($body['confirm_password'] ?? '');
      if (!preg_match('/\A[A-Za-z0-9._-]{3,50}\z/', $username)) out(['error' => 'Username must be 3 to 50 characters using letters, numbers, dots, underscores, or hyphens.'], 422);
      if (strlen($firstName) < 1 || strlen($firstName) > 60) out(['error' => 'Enter your first name (1 to 60 characters).'], 422);
      if (strlen($middleName) > 60) out(['error' => 'Middle name must be 60 characters or fewer.'], 422);
      if (strlen($lastName) < 1 || strlen($lastName) > 60) out(['error' => 'Enter your last name (1 to 60 characters).'], 422);
      if (strlen($name) > 120) out(['error' => 'Your full name must be 120 characters or fewer.'], 422);
      if (empty($body['accepted_terms'])) out(['error' => 'Accept the terms and conditions to create an account.'], 422);
      if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) out(['error' => 'Enter a valid email address.'], 422);
      if (strlen($password) < 10 || strlen($password) > 72) out(['error' => 'Password must be 10 to 72 characters.'], 422);
      if (!preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password)) out(['error' => 'Password must include at least one uppercase and one lowercase letter.'], 422);
      if (!hash_equals($password, $confirmPassword)) out(['error' => 'Passwords do not match.'], 422);
      try {
        $s = db()->prepare('INSERT INTO guest_accounts (username,name,first_name,middle_name,last_name,email,password_hash) VALUES (?,?,?,?,?,?,?)');
        $s->execute([$username, $name, $firstName, $middleName, $lastName, $email, password_hash($password, PASSWORD_DEFAULT)]);
      } catch (PDOException $e) {
        if ($e->getCode() === '23000') out(['error' => 'That username or email is already in use.'], 409);
        throw $e;
      }
      session_regenerate_id(true);
      $_SESSION['guest'] = [
        'id' => (int)db()->lastInsertId(), 'username' => $username, 'name' => $name,
        'first_name' => $firstName, 'middle_name' => $middleName, 'last_name' => $lastName, 'email' => $email,
      ];
      $_SESSION['guest_csrf'] = bin2hex(random_bytes(32));
      out(guest_account_response(), 201);

    case 'login':
      if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(['error' => 'Method not allowed.'], 405);
      verify_guest_csrf();
      $email = strtolower(trim((string)($body['email'] ?? '')));
      $password = (string)($body['password'] ?? '');
      if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') out(['error' => 'Enter your email and password.'], 422);
      ensure_guest_accounts();
      ensure_guest_name_fields();
      $s = db()->prepare('SELECT id,username,name,first_name,middle_name,last_name,email,password_hash FROM guest_accounts WHERE email = ? LIMIT 1');
      $s->execute([$email]); $guest = $s->fetch();
      if (!$guest || !password_verify($password, $guest['password_hash'])) out(['error' => 'Email or password is incorrect.'], 401);
      session_regenerate_id(true);
      unset($guest['password_hash']);
      $_SESSION['guest'] = $guest;
      $_SESSION['guest_csrf'] = bin2hex(random_bytes(32));
      out(guest_account_response());

    case 'update_guest_profile':
      if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(['error' => 'Method not allowed.'], 405);
      $guest = $_SESSION['guest'] ?? null;
      if (!$guest) out(['error' => 'Sign in to update your account.'], 401);
      verify_guest_csrf();
      $username = trim((string)($body['username'] ?? ''));
      $firstName = trim((string)($body['first_name'] ?? ''));
      $middleName = trim((string)($body['middle_name'] ?? ''));
      $lastName = trim((string)($body['last_name'] ?? ''));
      $name = trim($firstName . ' ' . ($middleName !== '' ? $middleName . ' ' : '') . $lastName);
      $email = strtolower(trim((string)($body['email'] ?? '')));
      $currentPassword = (string)($body['current_password'] ?? '');
      if (!preg_match('/\A[A-Za-z0-9._-]{3,50}\z/', $username)) out(['error' => 'Username must be 3 to 50 characters using letters, numbers, dots, underscores, or hyphens.'], 422);
      if (strlen($firstName) < 1 || strlen($firstName) > 60) out(['error' => 'Enter your first name (1 to 60 characters).'], 422);
      if (strlen($middleName) > 60) out(['error' => 'Middle name must be 60 characters or fewer.'], 422);
      if (strlen($lastName) < 1 || strlen($lastName) > 60) out(['error' => 'Enter your last name (1 to 60 characters).'], 422);
      if (strlen($name) > 120) out(['error' => 'Your full name must be 120 characters or fewer.'], 422);
      if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) out(['error' => 'Enter a valid email address (190 characters or fewer).'], 422);
      if ($currentPassword === '') out(['error' => 'Enter your current password to save account details.'], 422);
      ensure_guest_accounts();
      ensure_guest_name_fields();
      $pdo = db();
      $s = $pdo->prepare('SELECT email,password_hash FROM guest_accounts WHERE id=?');
      $s->execute([(int)$guest['id']]);
      $account = $s->fetch();
      if (!$account || !password_verify($currentPassword, $account['password_hash'])) out(['error' => 'Current password is incorrect.'], 401);
      ensure_reservation_email_length();
      try {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE guest_accounts SET username=?,name=?,first_name=?,middle_name=?,last_name=?,email=? WHERE id=?')
          ->execute([$username, $name, $firstName, $middleName, $lastName, $email, (int)$guest['id']]);
        if ($email !== $account['email']) {
          $pdo->prepare('UPDATE reservations SET email=? WHERE email=?')->execute([$email, $account['email']]);
        }
        update_guest_chat_identity($pdo, $account['email'], $email, $name);
        $pdo->commit();
      } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e->getCode() === '23000') out(['error' => 'That username or email is already in use.'], 409);
        throw $e;
      }
      $_SESSION['guest'] = [
        'id' => (int)$guest['id'], 'username' => $username, 'name' => $name,
        'first_name' => $firstName, 'middle_name' => $middleName, 'last_name' => $lastName, 'email' => $email,
      ];
      out(guest_account_response());

    case 'logout':
      if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(['error' => 'Method not allowed.'], 405);
      verify_guest_csrf();
      unset($_SESSION['guest']);
      session_regenerate_id(true);
      $_SESSION['guest_csrf'] = bin2hex(random_bytes(32));
      out(guest_account_response());

    case 'change_password':
      if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(['error' => 'Method not allowed.'], 405);
      $guest = $_SESSION['guest'] ?? null;
      if (!$guest) out(['error' => 'Sign in to change your password.'], 401);
      verify_guest_csrf();
      $currentPassword = (string)($body['current_password'] ?? '');
      $password = (string)($body['password'] ?? '');
      $confirmPassword = (string)($body['confirm_password'] ?? '');
      if ($currentPassword === '') out(['error' => 'Enter your current password.'], 422);
      if (strlen($password) < 10 || strlen($password) > 72) out(['error' => 'New password must be 10 to 72 characters.'], 422);
      if (!preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password)) out(['error' => 'New password must include at least one uppercase and one lowercase letter.'], 422);
      if (!hash_equals($password, $confirmPassword)) out(['error' => 'New passwords do not match.'], 422);
      ensure_guest_accounts();
      $s = db()->prepare('SELECT password_hash FROM guest_accounts WHERE id = ?');
      $s->execute([(int)$guest['id']]);
      $account = $s->fetch();
      if (!$account || !password_verify($currentPassword, $account['password_hash'])) out(['error' => 'Current password is incorrect.'], 401);
      db()->prepare('UPDATE guest_accounts SET password_hash = ? WHERE id = ?')
        ->execute([password_hash($password, PASSWORD_DEFAULT), (int)$guest['id']]);
      out(['ok' => true]);

    case 'theme':
      db()->exec("CREATE TABLE IF NOT EXISTS theme_settings (
        id TINYINT PRIMARY KEY, primary_color VARCHAR(7) NOT NULL DEFAULT '#33604C',
        accent_color VARCHAR(7) NOT NULL DEFAULT '#B26144', background_color VARCHAR(7) NOT NULL DEFAULT '#F4EDDD',
        text_color VARCHAR(7) NOT NULL DEFAULT '#262722', heading_font VARCHAR(40) NOT NULL DEFAULT 'Playfair Display',
        body_font VARCHAR(40) NOT NULL DEFAULT 'Lato', updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)");
      $s = db()->query('SELECT * FROM theme_settings WHERE id = 1');
      $theme = $s->fetch();
      if (!$theme) out(['primary' => '#33604C', 'accent' => '#B26144', 'background' => '#F4EDDD', 'text' => '#262722', 'heading_font' => 'Playfair Display', 'body_font' => 'Lato']);
      out(['primary' => $theme['primary_color'], 'accent' => $theme['accent_color'], 'background' => $theme['background_color'],
        'text' => $theme['text_color'], 'heading_font' => $theme['heading_font'], 'body_font' => $theme['body_font']]);

    case 'site_content':
      ensure_site_settings();
      ensure_room_management_fields();
      $keys = ['booking_login_required','hero_title','hero_text','about_title','about_text','cancellation_policy'];
      $placeholders = implode(',', array_fill(0, count($keys), '?'));
      $statement = db()->prepare("SELECT setting_key,setting_value FROM site_settings WHERE setting_key IN ($placeholders)");
      $statement->execute($keys);
      $content = [];
      foreach ($statement->fetchAll() as $row) $content[$row['setting_key']] = $row['setting_value'];
      $content['room_details'] = db()->query('SELECT code,type,beds,amenities FROM rooms ORDER BY FIELD(type,"std","fam","hall"),code')->fetchAll();
      out($content);

    case 'availability':
      if ($_SERVER['REQUEST_METHOD'] !== 'GET') out(['error' => 'Method not allowed.'], 405);
      $month = trim((string)($_GET['month'] ?? date('Y-m')));
      if (!preg_match('/^\d{4}-\d{2}$/', $month)) out(['error' => 'Choose a valid month.'], 422);
      $year = (int)substr($month, 0, 4);
      $monthNumber = (int)substr($month, 5, 2);
      if (!checkdate($monthNumber, 1, $year)) out(['error' => 'Choose a valid month.'], 422);
      $monthStart = sprintf('%04d-%02d-01', $year, $monthNumber);
      $monthEnd = (new DateTimeImmutable($monthStart))->modify('+1 month')->format('Y-m-d');
      ensure_room_management_fields();
      ensure_room_date_blocks();
      $rooms = db()->query("SELECT id, code, status FROM rooms ORDER BY FIELD(type,'std','fam','hall'), code")->fetchAll();
      $statement = db()->prepare("SELECT room_id, check_in, check_out FROM reservations
        WHERE status <> 'Cancelled' AND check_in < ? AND check_out > ?");
      $statement->execute([$monthEnd, $monthStart]);
      $bookingsByRoom = [];
      foreach ($statement->fetchAll() as $booking) {
        $bookingsByRoom[$booking['room_id']][] = $booking;
      }
      $statement = db()->prepare('SELECT room_id,block_from,block_until FROM room_date_blocks WHERE block_from < ? AND block_until >= ?');
      $statement->execute([$monthEnd, $monthStart]);
      $blocksByRoom = [];
      foreach ($statement->fetchAll() as $block) {
        $blocksByRoom[$block['room_id']][] = $block;
      }
      $days = [];
      $daysInMonth = (int)(new DateTimeImmutable($monthStart))->format('t');
      $todayDate = date('Y-m-d');
      for ($dayNumber = 1; $dayNumber <= $daysInMonth; $dayNumber++) {
        $date = sprintf('%s-%02d', $month, $dayNumber);
        $roomAvailability = [];
        foreach ($rooms as $room) {
          $booked = false;
          $blocked = $room['status'] !== 'Available';
          foreach ($bookingsByRoom[$room['id']] ?? [] as $booking) {
            if ($booking['check_in'] <= $date && $booking['check_out'] > $date) {
              $booked = true;
              break;
            }
          }
          foreach ($blocksByRoom[$room['id']] ?? [] as $block) {
            if ($block['block_from'] <= $date && $block['block_until'] >= $date) {
              $blocked = true;
              break;
            }
          }
          $roomAvailability[] = ['code' => $room['code'], 'available' => !$booked && !$blocked, 'booked' => $booked];
        }
        $days[] = ['date' => $date, 'past' => $date < $todayDate, 'rooms' => $roomAvailability];
      }
      out(['month' => $month, 'days' => $days]);

    case 'chat':
      db()->exec("CREATE TABLE IF NOT EXISTS chat_sessions (id INT AUTO_INCREMENT PRIMARY KEY, guest_key VARCHAR(64) NOT NULL UNIQUE, guest_name VARCHAR(120) DEFAULT '', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)");
      db()->exec("CREATE TABLE IF NOT EXISTS chat_messages (id INT AUTO_INCREMENT PRIMARY KEY, session_id INT NOT NULL, sender ENUM('guest','staff') NOT NULL, message TEXT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
      $key = trim((string)($_GET['key'] ?? ''));
      if (!preg_match('/^[a-zA-Z0-9_-]{16,64}$/', $key)) out(['error' => 'Invalid chat session.'], 422);
      $pdo = db();
      $stmt = $pdo->prepare('INSERT IGNORE INTO chat_sessions (guest_key, guest_name) VALUES (?,?)');
      $stmt->execute([$key, trim((string)($_GET['name'] ?? ''))]);
      $name = trim((string)($_GET['name'] ?? ''));
      if ($name !== '') {
        $stmt = $pdo->prepare('UPDATE chat_sessions SET guest_name=? WHERE guest_key=?');
        $stmt->execute([mb_substr($name, 0, 120), $key]);
      }
      $stmt = $pdo->prepare('SELECT id FROM chat_sessions WHERE guest_key = ?');
      $stmt->execute([$key]); $session = $stmt->fetch();
      if (isset($body['unsend_id'])) {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(['error' => 'Method not allowed.'], 405);
        $messageId = (int)$body['unsend_id'];
        if ($messageId < 1) out(['error' => 'Invalid message.'], 422);
        if (preg_match('/^guest_[a-f0-9]{1,48}$/i', $key)) {
          $guest = $_SESSION['guest'] ?? null;
          $expectedKey = $guest ? 'guest_' . substr(bin2hex($guest['email']), 0, 48) : '';
          if ($expectedKey === '' || !hash_equals($expectedKey, $key)) {
            out(['error' => 'Sign in to the account that sent this message before unsending it.'], 403);
          }
        }
        $delete = $pdo->prepare("DELETE FROM chat_messages WHERE id=? AND session_id=? AND sender='guest'");
        $delete->execute([$messageId, $session['id']]);
        if ($delete->rowCount() !== 1) out(['error' => 'Only your own messages can be unsent.'], 404);
      }
      if (($body['message'] ?? '') !== '') {
        $message = trim(strip_tags((string)$body['message']));
        if ($message === '') out(['error' => 'Enter a message.'], 422);
        $pdo->prepare('INSERT INTO chat_messages (session_id,sender,message) VALUES (?,?,?)')->execute([$session['id'], 'guest', mb_substr($message, 0, 2000)]);
      }
      $stmt = $pdo->prepare('SELECT id,sender,message,created_at FROM chat_messages WHERE session_id = ? ORDER BY id ASC');
      $stmt->execute([$session['id']]);
      out(['messages' => $stmt->fetchAll()]);

    case 'quote':
      [$t, $in, $o, $g, $n] = check($_GET);
      $r = free_room($t, $in, $o);
      out(['available' => (bool)$r, 'unit' => $r['code'] ?? null] + calc($t, $g, $n));

    case 'book':
      if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(['error' => 'Method not allowed.'], 405);
      $account = $_SESSION['guest'] ?? null;
      ensure_site_settings();
      $loginRequiredRow = db()->prepare('SELECT setting_value FROM site_settings WHERE setting_key=?');
      $loginRequiredRow->execute(['booking_login_required']);
      $loginRequired = (string)$loginRequiredRow->fetchColumn() !== '0';
      if (!$account && $loginRequired) out(['error' => 'Sign in to book a stay.'], 401);
      verify_guest_csrf();
      ensure_booking_payment_fields();
      [$t, $in, $o, $g, $n] = check($body);
      $phone = preg_replace('/[\s().-]/', '', trim((string)($body['phone'] ?? ''))) ?? '';
      if (substr($phone, 0, 3) === '+63') $phone = '0' . substr($phone, 3);
      if (!preg_match('/^09\d{9}$/', $phone)) {
        out(['error' => 'Enter a complete Philippine mobile number, such as 09774159086.'], 422);
      }
      if (empty($body['accepted'])) out(['error' => 'Please accept the terms and conditions.'], 422);
      ensure_room_management_fields();
      ensure_room_date_blocks();
      $pdo = db(); $pdo->beginTransaction();
      $pdo->prepare('SELECT id FROM rooms WHERE type = ? FOR UPDATE')->execute([$t]); // prevents double booking
      $r = free_room($t, $in, $o);
      if (!$r) { $pdo->rollBack(); out(['error' => 'Sorry, that room was just taken. Try other dates.'], 409); }
      $c = calc($t, $g, $n); $ref = 'BV-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
      $name = $account['name'] ?? trim((string)($body['name'] ?? ''));
      $email = $account['email'] ?? strtolower(trim((string)($body['email'] ?? '')));
      if (!$account) {
        if (strlen($name) < 2 || strlen($name) > 120) { $pdo->rollBack(); out(['error' => 'Enter your full name.'], 422); }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) { $pdo->rollBack(); out(['error' => 'Enter a valid email address.'], 422); }
      }
      $pdo->prepare('INSERT INTO reservations (ref,room_id,name,email,phone,check_in,check_out,guests,total,deposit) VALUES (?,?,?,?,?,?,?,?,?,?)')
          ->execute([$ref, $r['id'], $name, $email, $phone, $in, $o, $g, $c['total'], $c['deposit']]);
      $pdo->commit();
      out(['ref' => $ref, 'unit' => $r['code']] + $c);

    default: out(['error' => 'Unknown action.'], 404);
  }
} catch (Throwable $e) { out(['error' => 'Server error. Check config.php and the database.'], 500); }
