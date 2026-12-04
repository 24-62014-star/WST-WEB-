<?php
require __DIR__ . '/auth.php';
if (empty($_SESSION['admin'])) { header('Location: login.php'); exit; }
try {
  ensure_admin_roles();
  $statement = db()->prepare('SELECT role FROM admins WHERE username = ?');
  $statement->execute([$_SESSION['admin']]);
  $role = $statement->fetchColumn();
  if (!in_array($role, ['admin', 'staff'], true)) {
    session_destroy();
    header('Location: login.php');
    exit;
  }
  if ($role === 'admin') { header('Location: admin.php'); exit; }
  $isAdmin = false;
  require __DIR__ . '/dashboard_view.php';
} catch (Throwable $e) {
  error_log('Staff dashboard could not resolve account role: ' . $e->getMessage());
  http_response_code(500);
  exit('Staff dashboard is unavailable. Check the database connection.');
}
