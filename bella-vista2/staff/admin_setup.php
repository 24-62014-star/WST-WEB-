<?php
require __DIR__ . '/auth.php';
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
  http_response_code(404);
  exit;
}

$error = '';
$username = '';
$created = false;
$pdo = null;
$setupOpen = false;
$csrf = $_SESSION['admin_setup_csrf'] ?? bin2hex(random_bytes(32));
$_SESSION['admin_setup_csrf'] = $csrf;

try {
  ensure_admin_roles();
  $pdo = db();
  $setupOpen = (int)$pdo->query("SELECT COUNT(*) FROM admins WHERE role = 'admin'")->fetchColumn() === 0;
} catch (PDOException $e) {
  error_log('Admin setup could not check for existing administrators: ' . $e->getMessage());
  $error = 'Admin setup is unavailable. Check the database connection and try again.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo && $setupOpen) {
  $username = trim((string)($_POST['username'] ?? ''));
  $password = (string)($_POST['password'] ?? '');
  $confirmPassword = (string)($_POST['confirm_password'] ?? '');
  $providedCsrf = (string)($_POST['csrf'] ?? '');

  if (!hash_equals($csrf, $providedCsrf)) {
    $error = 'Your setup session expired. Refresh the page and try again.';
  } elseif (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
    $error = 'Username must be 3 to 50 characters and use only letters, numbers, dots, underscores, or hyphens.';
  } elseif (strlen($password) < 12 || strlen($password) > 72) {
    $error = 'Password must be 12 to 72 bytes.';
  } elseif (!hash_equals($password, $confirmPassword)) {
    $error = 'Passwords do not match.';
  } else {
    $lockAcquired = false;
    try {
      $lockAcquired = (int)$pdo->query("SELECT GET_LOCK('bella_vista_first_admin_setup', 5)")->fetchColumn() === 1;
      if (!$lockAcquired) {
        $error = 'Admin setup is busy. Please try again.';
      } elseif ((int)$pdo->query("SELECT COUNT(*) FROM admins WHERE role = 'admin'")->fetchColumn() > 0) {
        $setupOpen = false;
        $error = 'Admin setup is already complete. Please sign in.';
      } else {
        $statement = $pdo->prepare("INSERT INTO admins (username, password_hash, role) VALUES (?, ?, 'admin')");
        $statement->execute([$username, password_hash($password, PASSWORD_DEFAULT)]);
        $created = true;
      }
    } catch (PDOException $e) {
      error_log('Admin setup could not create the first administrator: ' . $e->getMessage());
      $error = $e->getCode() === '23000' ? 'That username already exists.' : 'Could not create the admin account. Please try again.';
    } finally {
      if ($lockAcquired) {
        try {
          $released = (int)$pdo->query("SELECT RELEASE_LOCK('bella_vista_first_admin_setup')")->fetchColumn() === 1;
          if (!$released) error_log('Admin setup database lock was not released.');
        } catch (PDOException $e) {
          error_log('Admin setup could not release its database lock: ' . $e->getMessage());
        }
      }
    }

    if ($created) {
      session_regenerate_id(true);
      $_SESSION['admin'] = $username;
      $_SESSION['fails'] = 0;
      unset($_SESSION['admin_setup_csrf']);
      header('Location: admin.php');
      exit;
    }
  }
}

function admin_setup_escape($value) {
  return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex,nofollow">
  <title>Set up admin access | Bella Vista</title>
  <link rel="stylesheet" href="../css/style.css">
</head>
<body class="auth-page">
  <nav class="auth-nav">
    <a class="logo" href="../index.html" aria-label="Bella Vista home"><img src="../LOGO.png" alt=""></a>
    <a class="cta" href="login.php">Staff sign in</a>
  </nav>
  <main class="auth-layout">
    <section class="auth-welcome">
      <p class="auth-eyebrow">ADMIN ACCESS</p>
      <h1>Set up your admin account.</h1>
      <p>This one-time local setup creates a separate administrator. Existing staff accounts remain staff.</p>
    </section>
    <section class="card auth-card">
      <h2>First admin setup</h2>
      <?php if ($setupOpen): ?>
        <form method="post">
          <input type="hidden" name="csrf" value="<?= admin_setup_escape($csrf) ?>">
          <label>Username<input name="username" autocomplete="username" minlength="3" maxlength="50" value="<?= admin_setup_escape($username) ?>" required></label>
          <label>Password<input name="password" type="password" autocomplete="new-password" minlength="12" maxlength="72" required></label>
          <label>Confirm password<input name="confirm_password" type="password" autocomplete="new-password" minlength="12" maxlength="72" required></label>
          <small>Use at least 12 characters. The password is stored as a secure hash.</small>
          <?php if ($error !== ''): ?><p class="err" role="alert"><?= admin_setup_escape($error) ?></p><?php endif; ?>
          <button class="btn" type="submit">Create admin account</button>
        </form>
      <?php else: ?>
        <p class="lead"><?= admin_setup_escape($error !== '' ? $error : 'Admin setup is already complete. Sign in with an admin account.') ?></p>
        <a class="btn" href="login.php">Go to staff sign in</a>
      <?php endif; ?>
    </section>
  </main>
</body>
</html>
