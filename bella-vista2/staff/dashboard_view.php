<?php
if (!isset($isAdmin) || !is_bool($isAdmin)) {
  http_response_code(404);
  exit;
}
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title><?= $isAdmin ? 'Bella Vista Admin Dashboard' : 'Bella Vista Staff Dashboard' ?></title><link rel="stylesheet" href="../css/style.css?v=21"></head><body>
<nav>
  <a class="logo" href="../index.html" aria-label="Bella Vista home"><img src="../LOGO.png" alt=""><span><?= $isAdmin ? 'Admin' : 'Staff' ?></span></a>
  <button class="nav-burger" type="button" aria-label="Open navigation" aria-expanded="false" aria-controls="adminNavLinks">&#9776;</button>
  <div class="nav-links" id="adminNavLinks">
  <a href="#dashboard">Dashboard</a>
  <a href="#reservations">Reservations</a>
  <button class="nav-menu-item" type="button" data-open-account-settings>Account settings</button>
  <?php if ($isAdmin): ?><a href="#websiteAppearance">Appearance</a><a href="#websiteContent">Landing content</a><a href="#roomManagement">Rooms</a><?php endif; ?>
  <a href="#helpDesk">Help desk</a>
  <a href="#" id="lo" class="cta">Sign out</a>
  </div>
</nav>
<section id="dashboard">
  <h2><?= $isAdmin ? 'Admin dashboard' : 'Staff dashboard' ?></h2>
  <div class="booking-actions" style="margin:0 0 16px">
    <button class="btn alt" id="dashboardRefresh" type="button">Refresh dashboard</button>
  </div>
  <div class="grid" id="stats"></div>
  <h3 id="reservations" style="margin-top:28px">Reservations</h3>
  <div class="booking-actions"><button class="btn alt reload-section" type="button" data-reload="reservations">Reload reservations</button></div>
  <?php if ($isAdmin): ?><p class="lead">Verify GCash payments before confirming them. For eligible cancellations, send the full deposit refund through GCash before marking it refunded.</p><?php endif; ?>
  <div class="card tbl"><table id="tb"></table></div>
  <h3 id="availability" style="margin-top:28px">Availability by date</h3>
  <button class="btn alt reload-section" type="button" data-reload="availability">Reload availability</button>
  <label class="availability-date-label">Check availability for
    <input type="date" id="availabilityDate" value="<?= htmlspecialchars(date('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>" required>
  </label>
  <div class="grid" id="av"></div>
  <h3 id="revenue" style="margin-top:28px">Revenue by room type</h3>
  <button class="btn alt reload-section" type="button" data-reload="revenue">Reload revenue</button><div class="card" id="rv"></div>

  <?php if ($isAdmin): ?>
  <h3 id="websiteAppearance" style="margin-top:28px">Website appearance</h3>
  <button class="btn alt reload-section" type="button" data-reload="appearance">Reload appearance</button>
  <div class="card appearance-panel">
    <div class="appearance-preview" id="appearancePreview">
      <small>Live preview</small><h2>Bella Vista</h2><p>Warm Filipino hospitality.</p>
      <button type="button" id="previewButton">Book a stay</button>
    </div>
    <form id="appearanceForm" class="appearance-form">
      <label>Primary color <input type="color" name="primary" value="#33604C"></label>
      <label>Button/accent color <input type="color" name="accent" value="#B26144"></label>
      <label>Page background <input type="color" name="background" value="#F4EDDD"></label>
      <label>Text color <input type="color" name="text" value="#262722"></label>
      <label>Heading font
        <select name="heading_font"><option>Playfair Display</option><option>Georgia</option><option>Fraunces</option></select>
      </label>
      <label>Body font
        <select name="body_font"><option>Lato</option><option>Figtree</option><option>Inter</option><option>Arial</option></select>
      </label>
      <div class="booking-actions">
        <button class="btn alt" type="button" id="resetAppearance">Reset to default</button>
        <button class="btn" type="submit">Publish appearance</button>
      </div>
      <p class="err" id="appearanceStatus"></p>
    </form>
  </div>

  <h3 id="websiteContent" style="margin-top:28px">Landing page content</h3>
  <button class="btn alt reload-section" type="button" data-reload="content">Reload landing content</button>
  <form id="siteContentForm" class="card appearance-form">
    <label>Booking login
      <select name="booking_login_required"><option value="1">Required</option><option value="0">Optional</option></select>
    </label>
    <label>Hero title<input name="hero_title" maxlength="180"></label>
    <label>Hero text<textarea name="hero_text" maxlength="500"></textarea></label>
    <label>About title<input name="about_title" maxlength="180"></label>
    <label>About text<textarea name="about_text" maxlength="1000"></textarea></label>
    <label>Cancellation policy<textarea name="cancellation_policy" maxlength="1000"></textarea></label>
    <div class="booking-actions">
      <button class="btn" type="submit">Publish landing page content</button>
    </div>
    <p class="err" id="siteContentStatus"></p>
  </form>

  <h3 id="roomManagement" style="margin-top:28px">Room management</h3>
  <button class="btn alt reload-section" type="button" data-reload="rooms">Reload rooms</button>
  <div class="card">
    <form id="roomForm" class="appearance-form">
      <input type="hidden" name="id" value="">
      <label>Room code<input name="code" maxlength="20" required></label>
      <label>Room type<select name="type"><option value="std">Standard</option><option value="fam">Family</option><option value="hall">Event Hall</option></select></label>
      <label>Status<select name="status"><option>Available</option><option>Maintenance</option><option>Renovation</option><option>Closed</option></select></label>
      <label>Number of beds <small>Leave blank if not applicable or not set.</small><input name="beds" type="number" min="1" max="30" step="1"></label>
      <label>Amenities <small>Separate items with commas or new lines.</small><textarea name="amenities" maxlength="2000" rows="3"></textarea></label>
      <div class="booking-actions">
        <button class="btn" type="submit">Save room</button>
      </div>
    </form>
    <div id="roomList" class="tbl"></div>
  </div>

  <h3 style="margin-top:24px">Room date blocks</h3>
  <p class="lead">Block a room for renovations, maintenance, or other closures. Blocked dates cannot be booked; ranges include both dates and cannot overlap active reservations.</p>
  <div class="card">
    <form id="roomBlockForm" class="appearance-form">
      <label>Room<select name="room_id" required><option value="">Choose a room</option></select></label>
      <label>From<input name="block_from" type="date" required></label>
      <label>Through<input name="block_until" type="date" required></label>
      <label>Reason <small>Optional, up to 200 characters.</small><input name="reason" maxlength="200"></label>
      <div class="booking-actions">
        <button class="btn" type="submit">Block dates</button>
      </div>
      <p class="err" id="roomBlockStatus" role="status" aria-live="polite"></p>
    </form>
    <div id="roomBlockList" class="tbl"></div>
  </div>
  <?php endif; ?>

  <h3 id="helpDesk" style="margin-top:28px">Help desk</h3>
  <button class="btn alt reload-section" type="button" data-reload="chat">Reload help desk</button>
  <div class="card chat-admin">
    <div class="chat-session-list" id="chatSessions"></div>
    <div class="chat-admin-main">
      <p class="chat-admin-status" id="chatAdminStatus" role="status" aria-live="polite"></p>
      <div class="chat-admin-messages" id="chatAdminMessages"><p class="lead">Select a conversation.</p></div>
      <form id="chatAdminForm" class="chat-admin-form">
        <input name="message" placeholder="Reply to guest..." autocomplete="off" maxlength="2000">
        <button class="btn" type="submit">Send</button>
      </form>
    </div>
  </div>
</section>
<div class="modal account-settings-modal" id="accountSettingsModal" role="dialog" aria-modal="true" aria-labelledby="accountSettingsTitle" aria-describedby="accountSettingsDescription" aria-hidden="true">
  <div class="account-settings-window">
    <header class="account-settings-header">
      <div>
        <p class="account-settings-eyebrow">SETTINGS</p>
        <h2 id="accountSettingsTitle">Account settings</h2>
        <p id="accountSettingsDescription">Manage your sign-in and account security.</p>
      </div>
      <button class="account-settings-close" id="accountSettingsClose" type="button" aria-label="Close account settings">&times;</button>
    </header>
    <div class="account-settings-layout">
      <aside class="account-settings-sidebar" aria-label="Account settings categories">
        <div class="account-settings-user">
          <span class="account-settings-avatar" aria-hidden="true"><?= htmlspecialchars(strtoupper(substr((string)$_SESSION['admin'], 0, 1)), ENT_QUOTES, 'UTF-8') ?></span>
          <div><strong data-account-username><?= htmlspecialchars((string)$_SESSION['admin'], ENT_QUOTES, 'UTF-8') ?></strong><span><?= $isAdmin ? 'Administrator' : 'Staff account' ?></span></div>
        </div>
        <div class="account-settings-nav-item" aria-current="page">
          <span aria-hidden="true">&#128274;</span>
          <span>Sign-in &amp; security</span>
        </div>
      </aside>
      <div class="account-settings-content">
        <section class="account-profile-section" aria-labelledby="accountProfileTitle">
          <div class="account-settings-section-heading">
            <div><h3 id="accountProfileTitle">Profile details</h3><p>Your username is used when signing in.</p></div>
          </div>
          <form id="accountProfileForm" class="account-form account-settings-form">
            <label>Username<input id="accountUsername" name="username" type="text" minlength="3" maxlength="50" autocomplete="username" required><small>3–50 characters: letters, numbers, dots, underscores, or hyphens.</small></label>
            <label>Current password<input name="current_password" type="password" autocomplete="current-password" required><small>Confirm your identity to save username changes.</small></label>
            <p class="err" id="accountProfileStatus" role="status" aria-live="polite"></p>
            <div class="account-settings-actions">
              <button class="btn" type="submit">Save profile</button>
            </div>
          </form>
        </section>
        <hr class="account-settings-divider">
        <div class="account-security-heading">
          <span class="account-security-icon" aria-hidden="true">&#128274;</span>
          <div><h3>Password</h3><p>Use a strong password that you don't use elsewhere.</p></div>
        </div>
        <form id="changeStaffForm" class="account-form account-settings-form">
          <label>Current password<input name="current_password" type="password" autocomplete="current-password" required></label>
          <label>New password<input name="password" type="password" minlength="12" maxlength="72" autocomplete="new-password" required><small>Use 12 to 72 characters.</small></label>
          <label>Confirm new password<input name="confirm_password" type="password" minlength="12" maxlength="72" autocomplete="new-password" required></label>
          <p class="err" id="changeStaffStatus" role="status" aria-live="polite"></p>
          <div class="account-settings-actions">
            <button class="btn alt" id="accountSettingsCancel" type="button">Cancel</button>
            <button class="btn" type="submit">Update password</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>
<div class="modal payment-confirm-modal" id="paymentConfirmModal" role="alertdialog" aria-modal="true" aria-labelledby="paymentConfirmTitle" aria-describedby="paymentConfirmMessage" aria-hidden="true">
  <div class="payment-confirm-dialog">
    <div class="payment-confirm-icon" aria-hidden="true">
      <svg viewBox="0 0 24 24" focusable="false"><path d="M12 3.25 20 7v5.5c0 4.5-3.1 7.2-8 9.25-4.9-2.05-8-4.75-8-9.25V7l8-3.75Z"/><path d="m8.5 12.25 2.25 2.25 4.75-5"/></svg>
    </div>
    <h2 id="paymentConfirmTitle">Confirm GCash payment</h2>
    <p id="paymentConfirmMessage">Have you verified this GCash transaction and confirmed that the payment reached the hotel account?</p>
    <p class="payment-confirm-reference" id="paymentConfirmReferenceWrap">Reference number <strong id="paymentConfirmReference"></strong></p>
    <p class="payment-confirm-note">Check this reference against the GCash receipt and verify the payment amount before confirming.</p>
    <p class="payment-confirm-status" id="paymentConfirmStatus" role="status" aria-live="polite"></p>
    <div class="payment-confirm-actions">
      <button class="btn alt" id="paymentConfirmCancel" type="button">Not yet</button>
      <button class="btn" id="paymentConfirmAccept" type="button">Yes, payment received</button>
    </div>
  </div>
</div>
<div class="modal dashboard-message-modal" id="dashboardMessageModal" role="alertdialog" aria-modal="true" aria-labelledby="dashboardMessageTitle" aria-describedby="dashboardMessageText" aria-hidden="true">
  <div class="dashboard-message-dialog">
    <div class="dashboard-message-icon" aria-hidden="true">!</div>
    <h2 id="dashboardMessageTitle">Unable to update reservation</h2>
    <p id="dashboardMessageText" role="status" aria-live="assertive"></p>
    <div class="payment-confirm-actions">
      <button class="btn" id="dashboardMessageClose" type="button">Got it</button>
    </div>
  </div>
</div>
<script src="admin.js?v=21"></script></body></html>
