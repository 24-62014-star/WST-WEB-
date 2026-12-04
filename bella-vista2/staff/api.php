<?php
require __DIR__ . '/auth.php';
header('Content-Type: application/json');
function out($d, $c = 200) { http_response_code($c); echo json_encode($d); exit; }
$body = json_decode(file_get_contents('php://input'), true) ?: [];
$a = $_GET['action'] ?? '';
if ($a !== 'login' && empty($_SESSION['admin'])) out(['error' => 'Please sign in.'], 401);
try {
  ensure_admin_roles();
  $currentStaff = null;
  if ($a !== 'login') {
    $s = db()->prepare('SELECT id, username, role FROM admins WHERE username = ?');
    $s->execute([$_SESSION['admin']]);
    $currentStaff = $s->fetch();
    if (!$currentStaff) {
      session_destroy();
      out(['error' => 'Please sign in.'], 401);
    }
  }
  switch ($a) {
    case 'login':
      $s = db()->prepare('SELECT * FROM admins WHERE username = ?'); $s->execute([$body['username'] ?? '']);
      $u = $s->fetch();
      if (!$u || !password_verify($body['password'] ?? '', $u['password_hash'])) {
        usleep(700000);
        out(['error' => 'Wrong username or password.'], 401);
      }
      session_regenerate_id(true); $_SESSION['admin'] = $u['username'];
      out(['ok' => true, 'role' => $u['role']]);

    case 'logout': session_destroy(); out(['ok' => true]);

    case 'account_profile':
      if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        out(['username' => $currentStaff['username'], 'role' => $currentStaff['role']]);
      }
      if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(['error' => 'Method not allowed.'], 405);
      $username = trim((string)($body['username'] ?? ''));
      $currentPassword = (string)($body['current_password'] ?? '');
      if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
        out(['error' => 'Username must be 3 to 50 characters and use letters, numbers, dots, underscores, or hyphens.'], 422);
      }
      if ($currentPassword === '') out(['error' => 'Enter your current password to save profile changes.'], 422);
      $account = db()->prepare('SELECT password_hash FROM admins WHERE id=?');
      $account->execute([(int)$currentStaff['id']]);
      $passwordHash = $account->fetchColumn();
      if (!$passwordHash || !password_verify($currentPassword, $passwordHash)) {
        out(['error' => 'Current password is incorrect.'], 401);
      }
      try {
        db()->prepare('UPDATE admins SET username=? WHERE id=?')->execute([$username, (int)$currentStaff['id']]);
      } catch (PDOException $e) {
        if ($e->getCode() === '23000') out(['error' => 'That username is already in use.'], 409);
        throw $e;
      }
      $_SESSION['admin'] = $username;
      out(['ok' => true, 'username' => $username, 'role' => $currentStaff['role']]);

    case 'dashboard':
      ensure_booking_payment_fields();
      ensure_room_management_fields();
      ensure_room_date_blocks();
      $pdo = db();
      $availabilityDate = trim((string)($_GET['date'] ?? date('Y-m-d')));
      if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $availabilityDate)
        || !checkdate((int)substr($availabilityDate, 5, 2), (int)substr($availabilityDate, 8, 2), (int)substr($availabilityDate, 0, 4))) {
        out(['error' => 'Choose a valid availability date.'], 422);
      }
      $res = $pdo->query("SELECT v.*, r.code, r.type FROM reservations v JOIN rooms r ON r.id = v.room_id ORDER BY v.created_at DESC")->fetchAll();
      $availability = $pdo->prepare("SELECT r.code, r.type, r.status AS room_status, v.status AS state, v.check_in, v.check_out,
          EXISTS(SELECT 1 FROM room_date_blocks b WHERE b.room_id=r.id AND b.block_from <= ? AND b.block_until >= ?) AS date_blocked
        FROM rooms r
        LEFT JOIN reservations v ON v.id = (
          SELECT x.id FROM reservations x WHERE x.room_id=r.id AND x.status <> 'Cancelled'
            AND x.check_in <= ? AND x.check_out > ? ORDER BY x.check_in, x.id LIMIT 1
        )
        ORDER BY r.id");
      $availability->execute([$availabilityDate, $availabilityDate, $availabilityDate, $availabilityDate]);
      $rooms = $availability->fetchAll();
      $rev = $pdo->query("SELECT r.type, SUM(v.total) AS revenue, COUNT(*) AS bookings FROM reservations v JOIN rooms r ON r.id = v.room_id
        WHERE v.status IN ('Confirmed','Completed') GROUP BY r.type")->fetchAll();
      out(['reservations' => $res, 'rooms' => $rooms, 'revenue' => $rev, 'role' => $currentStaff['role']]);

    case 'status':
      if ($currentStaff['role'] !== 'admin') out(['error' => 'Only admins can manage reservations.'], 403);
      ensure_booking_payment_fields();
      if (!in_array($body['status'] ?? '', ['Pending', 'Confirmed', 'Cancelled', 'Completed'])) out(['error' => 'Bad status.'], 422);
      if ($body['status'] === 'Confirmed') out(['error' => 'Confirm the GCash payment before confirming this reservation.'], 422);
      $bookingId = (int)($body['id'] ?? 0);
      $current = db()->prepare('SELECT status, payment_status, check_in, check_out FROM reservations WHERE id=?');
      $current->execute([$bookingId]);
      $reservation = $current->fetch();
      if (!$reservation) out(['error' => 'Reservation not found.'], 404);
      if ($body['status'] === 'Completed' && ($reservation['status'] !== 'Confirmed' || $reservation['payment_status'] !== 'Paid' || $reservation['check_out'] > date('Y-m-d'))) {
        out(['error' => 'Only paid, confirmed reservations that have checked out can be completed.'], 422);
      }
      if ($body['status'] === 'Cancelled' && !in_array($reservation['status'], ['Pending', 'Confirmed'], true)) {
        out(['error' => 'This reservation can no longer be cancelled.'], 422);
      }
      if ($body['status'] === 'Cancelled') {
        if ($reservation['check_in'] < date('Y-m-d')) out(['error' => 'Bookings that have already started can no longer be cancelled.'], 422);
        $refundStatus = booking_cancellation_refund_status($reservation['check_in'], $reservation['payment_status']);
        $update = db()->prepare("UPDATE reservations SET status='Cancelled', refund_status=?
          WHERE id=? AND status IN ('Pending','Confirmed')");
        $update->execute([$refundStatus, $bookingId]);
        if ($update->rowCount() !== 1) out(['error' => 'This reservation was updated by someone else. Refresh and try again.'], 409);
        out(['ok' => true, 'refund_status' => $refundStatus]);
      }
      db()->prepare('UPDATE reservations SET status = ? WHERE id = ?')->execute([$body['status'], $bookingId]);
      out(['ok' => true]);

    case 'confirm_payment':
      if ($currentStaff['role'] !== 'admin') out(['error' => 'Only admins can confirm payments.'], 403);
      ensure_booking_payment_fields();
      $bookingId = (int)($body['id'] ?? 0);
      if ($bookingId < 1) out(['error' => 'Invalid booking.'], 422);
      $referenceCheck = db()->prepare('SELECT payment_reference FROM reservations WHERE id=?');
      $referenceCheck->execute([$bookingId]);
      $reference = trim((string)($referenceCheck->fetchColumn() ?: ''));
      if (!preg_match('/^\d{13,20}$/', $reference)) {
        out(['error' => 'Cannot confirm: a valid 13 to 20 digit GCash reference number is required.'], 422);
      }
      $statement = db()->prepare("UPDATE reservations SET payment_status='Paid',
        status=CASE WHEN status='Pending' THEN 'Confirmed' ELSE status END
        WHERE id=? AND payment_status IN ('Unpaid','Submitted') AND status IN ('Pending','Confirmed')
          AND payment_reference REGEXP '^[0-9]{13,20}$'");
      $statement->execute([$bookingId]);
      if ($statement->rowCount() !== 1) out(['error' => 'This booking is not awaiting payment confirmation. Refresh the dashboard and try again.'], 409);
      out(['ok' => true]);

    case 'confirm_refund':
      if ($currentStaff['role'] !== 'admin') out(['error' => 'Only admins can confirm refunds.'], 403);
      ensure_booking_payment_fields();
      $bookingId = (int)($body['id'] ?? 0);
      if ($bookingId < 1) out(['error' => 'Invalid booking.'], 422);
      $statement = db()->prepare("UPDATE reservations SET refund_status='Refunded'
        WHERE id=? AND status='Cancelled' AND refund_status='Requested'");
      $statement->execute([$bookingId]);
      if ($statement->rowCount() !== 1) out(['error' => 'This booking is not awaiting a refund. Refresh the dashboard and try again.'], 409);
      out(['ok' => true]);

    case 'decline_refund':
      if ($currentStaff['role'] !== 'admin') out(['error' => 'Only admins can review refunds.'], 403);
      ensure_booking_payment_fields();
      $bookingId = (int)($body['id'] ?? 0);
      if ($bookingId < 1) out(['error' => 'Invalid booking.'], 422);
      $statement = db()->prepare("UPDATE reservations SET refund_status='Not Eligible'
        WHERE id=? AND status='Cancelled' AND refund_status='Requested'");
      $statement->execute([$bookingId]);
      if ($statement->rowCount() !== 1) out(['error' => 'This refund request has already been updated. Refresh the dashboard and try again.'], 409);
      out(['ok' => true]);

    case 'create_staff':
      if ($currentStaff['role'] !== 'admin') out(['error' => 'Only admins can create staff accounts.'], 403);
      $username = trim((string)($body['username'] ?? ''));
      $password = (string)($body['password'] ?? '');
      $confirmPassword = (string)($body['confirm_password'] ?? '');
      if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) out(['error' => 'Username must be 3 to 50 characters and use letters, numbers, dots, underscores, or hyphens.'], 422);
      if (strlen($password) < 12 || strlen($password) > 72) out(['error' => 'Password must be 12 to 72 characters.'], 422);
      if (!hash_equals($password, $confirmPassword)) out(['error' => 'Passwords do not match.'], 422);
      try {
        db()->prepare("INSERT INTO admins (username, password_hash, role) VALUES (?, ?, 'staff')")->execute([$username, password_hash($password, PASSWORD_DEFAULT)]);
      } catch (PDOException $e) {
        if ($e->getCode() === '23000') out(['error' => 'That staff username already exists.'], 409);
        throw $e;
      }
      out(['ok' => true]);

    case 'create_admin':
      if ($currentStaff['role'] !== 'admin') out(['error' => 'Only admins can create administrator accounts.'], 403);
      $username = trim((string)($body['username'] ?? ''));
      $password = (string)($body['password'] ?? '');
      $confirmPassword = (string)($body['confirm_password'] ?? '');
      if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) out(['error' => 'Username must be 3 to 50 characters and use letters, numbers, dots, underscores, or hyphens.'], 422);
      if (strlen($password) < 12 || strlen($password) > 72) out(['error' => 'Password must be 12 to 72 characters.'], 422);
      if (!hash_equals($password, $confirmPassword)) out(['error' => 'Passwords do not match.'], 422);
      try {
        db()->prepare("INSERT INTO admins (username, password_hash, role) VALUES (?, ?, 'admin')")->execute([$username, password_hash($password, PASSWORD_DEFAULT)]);
      } catch (PDOException $e) {
        if ($e->getCode() === '23000') out(['error' => 'That administrator username already exists.'], 409);
        throw $e;
      }
      out(['ok' => true]);

    case 'site_content':
      if ($currentStaff['role'] !== 'admin') out(['error' => 'Only admins can change website content.'], 403);
      ensure_site_settings();
      if (!empty($body)) {
        $allowed = ['booking_login_required','hero_title','hero_text','about_title','about_text','cancellation_policy'];
        $statement = db()->prepare('INSERT INTO site_settings (setting_key,setting_value) VALUES (?,?)
          ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
        foreach ($allowed as $key) {
          if (!array_key_exists($key, $body)) continue;
          $value = $key === 'booking_login_required'
            ? (!empty($body[$key]) ? '1' : '0')
            : trim(strip_tags((string)$body[$key]));
          if ($key !== 'booking_login_required' && $value === '') out(['error' => 'Website content fields cannot be empty.'], 422);
          $statement->execute([$key, $value]);
        }
        out(['ok' => true]);
      }
      $rows = db()->query('SELECT setting_key,setting_value FROM site_settings')->fetchAll();
      $content = [];
      foreach ($rows as $row) $content[$row['setting_key']] = $row['setting_value'];
      out(['content' => $content]);

    case 'rooms':
      ensure_room_management_fields();
      if (!empty($body)) {
        if ($currentStaff['role'] !== 'admin') out(['error' => 'Only admins can manage rooms.'], 403);
        $code = trim((string)($body['code'] ?? ''));
        $type = (string)($body['type'] ?? '');
        $status = (string)($body['status'] ?? '');
        $bedsValue = trim((string)($body['beds'] ?? ''));
        $amenities = trim(strip_tags((string)($body['amenities'] ?? '')));
        if (!preg_match('/^[A-Za-z0-9 -]{1,20}$/', $code)) out(['error' => 'Use a room code of 1 to 20 letters, numbers, spaces, or hyphens.'], 422);
        if (!in_array($type, ['std','fam','hall'], true)) out(['error' => 'Choose a valid room type.'], 422);
        if (!in_array($status, ['Available','Maintenance','Renovation','Closed'], true)) out(['error' => 'Choose a valid room status.'], 422);
        if ($bedsValue !== '' && (!ctype_digit($bedsValue) || (int)$bedsValue < 1 || (int)$bedsValue > 30)) {
          out(['error' => 'Beds must be a whole number between 1 and 30, or left blank.'], 422);
        }
        if (mb_strlen($amenities) > 2000) out(['error' => 'Amenities must be 2,000 characters or fewer.'], 422);
        $beds = $bedsValue === '' ? null : (int)$bedsValue;
        if (!empty($body['id'])) {
          $statement = db()->prepare('UPDATE rooms SET code=?,type=?,status=?,beds=?,amenities=? WHERE id=?');
          $statement->execute([$code, $type, $status, $beds, $amenities, (int)$body['id']]);
        } else {
          try {
            db()->prepare('INSERT INTO rooms (code,type,status,beds,amenities) VALUES (?,?,?,?,?)')
              ->execute([$code, $type, $status, $beds, $amenities]);
          } catch (PDOException $e) {
            if ($e->getCode() === '23000') out(['error' => 'That room code already exists.'], 409);
            throw $e;
          }
        }
        out(['ok' => true]);
      }
      out(['rooms' => db()->query('SELECT id,code,type,status,beds,amenities FROM rooms ORDER BY FIELD(type,"std","fam","hall"),code')->fetchAll()]);

    case 'room_blocks':
      if ($currentStaff['role'] !== 'admin') out(['error' => 'Only admins can manage date blocks.'], 403);
      ensure_room_date_blocks();
      if (!in_array($_SERVER['REQUEST_METHOD'], ['GET','POST'], true)) out(['error' => 'Method not allowed.'], 405);
      if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!empty($body['delete_id'])) {
          $delete = db()->prepare('DELETE FROM room_date_blocks WHERE id=?');
          $delete->execute([(int)$body['delete_id']]);
          if (!$delete->rowCount()) out(['error' => 'Date block not found.'], 404);
          out(['ok' => true]);
        }
        $roomId = (int)($body['room_id'] ?? 0);
        $blockFrom = trim((string)($body['block_from'] ?? ''));
        $blockUntil = trim((string)($body['block_until'] ?? ''));
        $reason = trim(strip_tags((string)($body['reason'] ?? '')));
        $isValidDate = static function ($value) {
          return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1
            && checkdate((int)substr($value, 5, 2), (int)substr($value, 8, 2), (int)substr($value, 0, 4));
        };
        if ($roomId < 1) out(['error' => 'Choose a room to block.'], 422);
        if (!$isValidDate($blockFrom) || !$isValidDate($blockUntil) || $blockFrom < date('Y-m-d') || $blockUntil < $blockFrom) {
          out(['error' => 'Choose a valid date range starting today or later.'], 422);
        }
        if (mb_strlen($reason) > 200) out(['error' => 'The reason must be 200 characters or fewer.'], 422);
        $pdo = db();
        $pdo->beginTransaction();
        try {
          $room = $pdo->prepare('SELECT id FROM rooms WHERE id=? FOR UPDATE');
          $room->execute([$roomId]);
          if (!$room->fetch()) {
            $pdo->rollBack();
            out(['error' => 'Room not found.'], 404);
          }
          $blockEndExclusive = (new DateTimeImmutable($blockUntil))->modify('+1 day')->format('Y-m-d');
          $reservation = $pdo->prepare("SELECT id FROM reservations
            WHERE room_id=? AND status <> 'Cancelled' AND check_in < ? AND check_out > ? LIMIT 1");
          $reservation->execute([$roomId, $blockEndExclusive, $blockFrom]);
          if ($reservation->fetch()) {
            $pdo->rollBack();
            out(['error' => 'This date range overlaps an active reservation. Update or cancel that reservation before blocking these dates.'], 409);
          }
          $pdo->prepare('INSERT INTO room_date_blocks (room_id,block_from,block_until,reason) VALUES (?,?,?,?)')
            ->execute([$roomId, $blockFrom, $blockUntil, $reason]);
          $pdo->commit();
        } catch (Throwable $e) {
          if ($pdo->inTransaction()) $pdo->rollBack();
          throw $e;
        }
        out(['ok' => true]);
      }
      out(['blocks' => db()->query("SELECT b.id,b.room_id,r.code,b.block_from,b.block_until,b.reason
        FROM room_date_blocks b JOIN rooms r ON r.id=b.room_id
        ORDER BY b.block_from,b.id")->fetchAll()]);

    case 'change_staff_password':
      $currentPassword = (string)($body['current_password'] ?? '');
      $password = (string)($body['password'] ?? '');
      $confirmPassword = (string)($body['confirm_password'] ?? '');
      if ($currentPassword === '') out(['error' => 'Enter your current password.'], 422);
      if (strlen($password) < 12 || strlen($password) > 72) out(['error' => 'Password must be 12 to 72 characters.'], 422);
      if (!hash_equals($password, $confirmPassword)) out(['error' => 'Passwords do not match.'], 422);
      $s = db()->prepare('SELECT id, password_hash FROM admins WHERE username = ?');
      $s->execute([$_SESSION['admin']]);
      $admin = $s->fetch();
      if (!$admin || !password_verify($currentPassword, $admin['password_hash'])) out(['error' => 'Current password is incorrect.'], 401);
      db()->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')
        ->execute([password_hash($password, PASSWORD_DEFAULT), (int)$admin['id']]);
      out(['ok' => true]);

    case 'appearance':
      if ($currentStaff['role'] !== 'admin') out(['error' => 'Only admins can change website appearance.'], 403);
      db()->exec("CREATE TABLE IF NOT EXISTS theme_settings (
        id TINYINT PRIMARY KEY, primary_color VARCHAR(7) NOT NULL DEFAULT '#33604C',
        accent_color VARCHAR(7) NOT NULL DEFAULT '#B26144', background_color VARCHAR(7) NOT NULL DEFAULT '#F4EDDD',
        text_color VARCHAR(7) NOT NULL DEFAULT '#262722', heading_font VARCHAR(40) NOT NULL DEFAULT 'Playfair Display',
        body_font VARCHAR(40) NOT NULL DEFAULT 'Lato', updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)");
      if (!empty($body)) {
        $colors = ['primary' => 'primary_color', 'accent' => 'accent_color', 'background' => 'background_color', 'text' => 'text_color'];
        foreach ($colors as $key => $column) {
          if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $body[$key] ?? '')) out(['error' => 'Use valid six-digit hex colors.'], 422);
        }
        $heading = in_array($body['heading_font'] ?? '', ['Playfair Display','Georgia','Fraunces']) ? $body['heading_font'] : 'Playfair Display';
        $bodyFont = in_array($body['body_font'] ?? '', ['Lato','Figtree','Inter','Arial']) ? $body['body_font'] : 'Lato';
        $s = db()->prepare('UPDATE theme_settings SET primary_color=?,accent_color=?,background_color=?,text_color=?,heading_font=?,body_font=? WHERE id=1');
        $s->execute([$body['primary'], $body['accent'], $body['background'], $body['text'], $heading, $bodyFont]);
        if (!$s->rowCount()) db()->prepare('INSERT INTO theme_settings (id,primary_color,accent_color,background_color,text_color,heading_font,body_font) VALUES (1,?,?,?,?,?,?)')
          ->execute([$body['primary'], $body['accent'], $body['background'], $body['text'], $heading, $bodyFont]);
        out(['ok' => true]);
      }
      $s = db()->query('SELECT * FROM theme_settings WHERE id=1');
      out(['theme' => $s->fetch() ?: ['primary_color'=>'#33604C','accent_color'=>'#B26144','background_color'=>'#F4EDDD','text_color'=>'#262722','heading_font'=>'Playfair Display','body_font'=>'Lato']]);

    case 'chat_sessions':
      db()->exec("CREATE TABLE IF NOT EXISTS chat_sessions (id INT AUTO_INCREMENT PRIMARY KEY, guest_key VARCHAR(64) NOT NULL UNIQUE, guest_name VARCHAR(120) DEFAULT '', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)");
      db()->exec("CREATE TABLE IF NOT EXISTS chat_messages (id INT AUTO_INCREMENT PRIMARY KEY, session_id INT NOT NULL, sender ENUM('guest','staff') NOT NULL, message TEXT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
      $rows = db()->query('SELECT s.id,s.guest_name,s.updated_at,
        (SELECT message FROM chat_messages m WHERE m.session_id=s.id ORDER BY m.id DESC LIMIT 1) AS last_message,
        (SELECT sender FROM chat_messages m WHERE m.session_id=s.id ORDER BY m.id DESC LIMIT 1) AS last_sender
        FROM chat_sessions s ORDER BY s.updated_at DESC')->fetchAll();
      out(['sessions' => $rows]);

    case 'chat_messages':
      $id = (int)($body['session_id'] ?? $_GET['session_id'] ?? 0);
      if (!$id) out(['error' => 'Select a conversation.'], 422);
      if (isset($body['unsend_id'])) {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(['error' => 'Method not allowed.'], 405);
        $messageId = (int)$body['unsend_id'];
        if ($messageId < 1) out(['error' => 'Invalid message.'], 422);
        $delete = db()->prepare("DELETE FROM chat_messages WHERE id=? AND session_id=? AND sender='staff'");
        $delete->execute([$messageId, $id]);
        if ($delete->rowCount() !== 1) out(['error' => 'Only staff replies in this conversation can be unsent.'], 404);
        out(['ok' => true]);
      }
      if (($body['message'] ?? '') !== '') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(['error' => 'Method not allowed.'], 405);
        $message = trim(strip_tags((string)$body['message']));
        if ($message !== '') db()->prepare('INSERT INTO chat_messages (session_id,sender,message) VALUES (?,"staff",?)')->execute([$id, mb_substr($message, 0, 2000)]);
      }
      $s = db()->prepare('SELECT id,sender,message,created_at FROM chat_messages WHERE session_id=? ORDER BY id ASC');
      $s->execute([$id]); out(['messages' => $s->fetchAll()]);

    default: out(['error' => 'Unknown action.'], 404);
  }
} catch (Throwable $e) { out(['error' => 'Server error. Check config.php and the database.'], 500); }
