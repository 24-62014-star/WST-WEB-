<?php
require __DIR__ . '/auth.php';
if (!empty($_SESSION['admin'])) { header('Location: index.php'); exit; }
unset($_SESSION['lock'], $_SESSION['fails']);
$adminSetupAvailable = false;
try {
  ensure_admin_roles();
  $adminSetupAvailable = (int)db()->query("SELECT COUNT(*) FROM admins WHERE role = 'admin'")->fetchColumn() === 0;
} catch (PDOException $e) {
  error_log('Staff login could not check setup status: ' . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Staff sign-in</title><link rel="stylesheet" href="../css/style.css"></head><body>
<section style="max-width:420px;padding-top:12vh"><form class="card" id="lf"><h2>Bella Vista staff</h2>
<label>Username<input name="username" autocomplete="username" required></label>
<label>Password<input name="password" type="password" autocomplete="current-password" required></label>
<button class="btn">Sign in</button> <span class="err" id="er"></span></form></section>
<?php if ($adminSetupAvailable): ?><p style="text-align:center"><a href="admin_setup.php">Set up the first admin account</a> (local access only)</p><?php endif; ?>
<script>
document.getElementById('lf').addEventListener('submit', async e => {
  e.preventDefault(); const f = e.target.elements;
  const r = await fetch('api.php?action=login', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ username: f.username.value, password: f.password.value }) });
  const result = await r.json();
  if (r.ok) location.href = result.role === 'admin' ? 'admin.php' : 'index.php';
  else document.getElementById('er').textContent = result.error;
});
</script></body></html>
