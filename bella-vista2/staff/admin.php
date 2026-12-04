<?php
require __DIR__ . '/auth.php';
if (empty($_SESSION['admin'])) { header('Location: login.php'); exit; }
try {
  ensure_admin_roles();
  $statement = db()->prepare('SELECT role FROM admins WHERE username = ?');
  $statement->execute([$_SESSION['admin']]);
  if ($statement->fetchColumn() !== 'admin') {
    header('Location: index.php');
    exit;
  }
  $isAdmin = true;
  require __DIR__ . '/dashboard_view.php';
} catch (Throwable $e) {
  error_log('Admin dashboard could not resolve account role: ' . $e->getMessage());
  http_response_code(500);
  exit('Admin dashboard is unavailable. Check the database connection.');
}
