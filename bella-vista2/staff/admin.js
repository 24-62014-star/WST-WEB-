const $ = s => document.querySelector(s), P = n => '₱' + Number(n || 0).toLocaleString('en-PH');
const navBurger = $('.nav-burger');
const navLinks = $('.nav-links');
if (navBurger && navLinks) {
  const closeNavigation = () => {
    navLinks.classList.remove('open');
    navBurger.setAttribute('aria-expanded', 'false');
    navBurger.setAttribute('aria-label', 'Open navigation');
  };
  navBurger.addEventListener('click', () => {
    const open = navLinks.classList.toggle('open');
    navBurger.setAttribute('aria-expanded', String(open));
    navBurger.setAttribute('aria-label', open ? 'Close navigation' : 'Open navigation');
  });
  navLinks.querySelectorAll('a').forEach(link => link.addEventListener('click', () => {
    closeNavigation();
  }));
  document.addEventListener('click', event => {
    if (!navLinks.contains(event.target) && !navBurger.contains(event.target)) closeNavigation();
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape') closeNavigation();
  });
}
const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
const chatTime = value => {
  const date = new Date(String(value).replace(' ', 'T'));
  return Number.isNaN(date.getTime()) ? '' : date.toLocaleTimeString('en-PH', { hour: 'numeric', minute: '2-digit' });
};
const NAMES = { std: 'Standard Rooms', fam: 'Family Rooms', hall: 'Event Hall' };
const api = (a, body) => fetch('api.php?action=' + a, body ? { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) } : {});
const paymentConfirmModal = $('#paymentConfirmModal');
const paymentConfirmStatus = $('#paymentConfirmStatus');
const paymentConfirmCancel = $('#paymentConfirmCancel');
const paymentConfirmAccept = $('#paymentConfirmAccept');
const paymentConfirmReference = $('#paymentConfirmReference');
const dashboardMessageModal = $('#dashboardMessageModal');
const dashboardMessageText = $('#dashboardMessageText');
const dashboardMessageClose = $('#dashboardMessageClose');
const accountSettingsModal = $('#accountSettingsModal');
const accountSettingsClose = $('#accountSettingsClose');
const accountSettingsCancel = $('#accountSettingsCancel');
const accountSettingsTrigger = document.querySelector('[data-open-account-settings]');
const changeStaffForm = $('#changeStaffForm');
const accountProfileForm = $('#accountProfileForm');
const accountProfileStatus = $('#accountProfileStatus');
let pendingPaymentButton = null;
let paymentConfirmTrigger = null;
let accountSettingsOpener = null;
let dashboardMessageTrigger = null;
function showDashboardMessage(message) {
  dashboardMessageTrigger = document.activeElement;
  dashboardMessageText.textContent = message;
  dashboardMessageModal.classList.add('open');
  dashboardMessageModal.setAttribute('aria-hidden', 'false');
  document.body.classList.add('modal-open');
  dashboardMessageClose.focus();
}
function closeDashboardMessage() {
  dashboardMessageModal.classList.remove('open');
  dashboardMessageModal.setAttribute('aria-hidden', 'true');
  if (!document.querySelector('.modal.open')) document.body.classList.remove('modal-open');
  if (dashboardMessageTrigger && dashboardMessageTrigger.isConnected) dashboardMessageTrigger.focus();
}
dashboardMessageClose.addEventListener('click', closeDashboardMessage);
dashboardMessageModal.addEventListener('click', event => {
  if (event.target === dashboardMessageModal) closeDashboardMessage();
});
document.addEventListener('keydown', event => {
  if (!dashboardMessageModal.classList.contains('open')) return;
  if (event.key === 'Escape') closeDashboardMessage();
  else if (event.key === 'Tab') {
    event.preventDefault();
    dashboardMessageClose.focus();
  }
});
function openAccountSettings() {
  accountSettingsOpener = accountSettingsTrigger;
  accountSettingsModal.classList.add('open');
  accountSettingsModal.setAttribute('aria-hidden', 'false');
  document.body.classList.add('modal-open');
  loadAccountProfile();
  $('#accountUsername').focus();
}
async function loadAccountProfile() {
  accountProfileStatus.textContent = '';
  try {
    const response = await api('account_profile');
    const result = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(result.error || 'Unable to load account details.');
    $('#accountUsername').value = result.username || '';
  } catch (error) {
    accountProfileStatus.textContent = error instanceof TypeError
      ? 'Could not reach the account service.'
      : error.message;
  }
}
function closeAccountSettings() {
  accountSettingsModal.classList.remove('open');
  accountSettingsModal.setAttribute('aria-hidden', 'true');
  document.body.classList.remove('modal-open');
  changeStaffForm.reset();
  $('#changeStaffStatus').textContent = '';
  accountProfileForm.reset();
  accountProfileStatus.textContent = '';
  if (accountSettingsOpener) accountSettingsOpener.focus();
}
accountSettingsTrigger.addEventListener('click', () => {
  navLinks.classList.remove('open');
  navBurger.setAttribute('aria-expanded', 'false');
  navBurger.setAttribute('aria-label', 'Open navigation');
  openAccountSettings();
});
accountSettingsClose.addEventListener('click', closeAccountSettings);
accountSettingsCancel.addEventListener('click', closeAccountSettings);
accountSettingsModal.addEventListener('click', event => {
  if (event.target === accountSettingsModal) closeAccountSettings();
});
accountProfileForm.onsubmit = async event => {
  event.preventDefault();
  const submitButton = accountProfileForm.querySelector('button[type="submit"]');
  submitButton.disabled = true;
  accountProfileStatus.textContent = 'Saving profile...';
  try {
    const response = await api('account_profile', Object.fromEntries(new FormData(accountProfileForm)));
    const result = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(result.error || 'Unable to save account details.');
    $('#accountUsername').value = result.username;
    accountProfileForm.elements.current_password.value = '';
    document.querySelectorAll('[data-account-username]').forEach(element => { element.textContent = result.username; });
    document.querySelectorAll('.account-settings-avatar').forEach(element => {
      element.textContent = result.username.slice(0, 1).toUpperCase();
    });
    accountProfileStatus.textContent = 'Username updated successfully.';
  } catch (error) {
    accountProfileStatus.textContent = error instanceof TypeError
      ? 'Could not reach the account service. Please try again.'
      : error.message;
  } finally {
    submitButton.disabled = false;
  }
};
document.addEventListener('keydown', event => {
  if (!accountSettingsModal.classList.contains('open')) return;
  if (event.key === 'Escape') {
    closeAccountSettings();
  } else if (event.key === 'Tab') {
    const focusable = Array.from(accountSettingsModal.querySelectorAll('button:not([disabled]), input:not([disabled])'));
    const first = focusable[0], last = focusable[focusable.length - 1];
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first.focus();
    }
  }
});
function closePaymentConfirm() {
  if (!paymentConfirmModal) return;
  paymentConfirmModal.classList.remove('open');
  paymentConfirmModal.setAttribute('aria-hidden', 'true');
  document.body.classList.remove('modal-open');
  pendingPaymentButton = null;
  if (paymentConfirmTrigger) paymentConfirmTrigger.focus();
}
function openPaymentConfirm(button) {
  const reference = String(button.dataset.paymentReference || '').trim();
  if (!/^\d{13,20}$/.test(reference)) return;
  pendingPaymentButton = button;
  paymentConfirmTrigger = button;
  paymentConfirmStatus.textContent = '';
  paymentConfirmReference.textContent = reference;
  paymentConfirmAccept.disabled = false;
  paymentConfirmCancel.disabled = false;
  paymentConfirmModal.classList.add('open');
  paymentConfirmModal.setAttribute('aria-hidden', 'false');
  document.body.classList.add('modal-open');
  paymentConfirmCancel.focus();
}
paymentConfirmCancel.addEventListener('click', closePaymentConfirm);
paymentConfirmModal.addEventListener('click', event => {
  if (event.target === paymentConfirmModal) closePaymentConfirm();
});
document.addEventListener('keydown', event => {
  if (!paymentConfirmModal.classList.contains('open')) return;
  if (event.key === 'Escape') {
    closePaymentConfirm();
  } else if (event.key === 'Tab') {
    const focusable = [paymentConfirmCancel, paymentConfirmAccept].filter(button => !button.disabled);
    if (!focusable.length) return;
    const first = focusable[0], last = focusable[focusable.length - 1];
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first.focus();
    }
  }
});
paymentConfirmAccept.addEventListener('click', async () => {
  if (!pendingPaymentButton) return;
  const button = pendingPaymentButton;
  button.disabled = true;
  paymentConfirmAccept.disabled = true;
  paymentConfirmCancel.disabled = true;
  paymentConfirmStatus.textContent = 'Confirming payment...';
  try {
    const response = await api('confirm_payment', { id: +button.dataset.paymentId });
    const result = await response.json();
    if (!response.ok) throw new Error(result.error || 'Unable to confirm payment.');
    closePaymentConfirm();
    await load();
  } catch (error) {
    paymentConfirmStatus.textContent = error instanceof TypeError
      ? 'Could not reach the payment service. Please try again.'
      : error.message;
    paymentConfirmAccept.disabled = false;
    paymentConfirmCancel.disabled = false;
    button.disabled = false;
  }
});

async function load() {
  const selectedDate = $('#availabilityDate').value;
  if (!selectedDate) {
    $('#av').innerHTML = '<div class="card lead">Choose a date to check availability.</div>';
    return;
  }
  const r = await api('dashboard&date=' + encodeURIComponent(selectedDate));
  if (r.status === 401) return location.href = 'login.php';
  const j = await r.json();
  if (!r.ok) {
    $('#av').innerHTML = `<div class="card no">${esc(j.error || 'Unable to load availability.')}</div>`;
    return;
  }
  const R = j.reservations, rev = j.revenue.reduce((a, x) => a + +x.revenue, 0);
  const isAdmin = j.role === 'admin';
  $('#stats').innerHTML = [['Reservations', R.length], ['Pending', R.filter(x => x.status === 'Pending').length],
    ['Confirmed bookings', R.filter(x => x.status === 'Confirmed').length], ['Revenue (confirmed)', P(rev)]]
    .map(([l, v]) => `<div class="card">${l}<div class="price">${v}</div></div>`).join('');
  $('#tb').innerHTML = '<tr><th>Ref</th><th>Guest</th><th>Unit</th><th>Dates</th><th>Pax</th><th>Total</th><th>Reservation</th><th>Payment</th><th>Refund</th><th>Actions</th></tr>' +
    R.map(x => {
      const paymentReference = String(x.payment_reference || '').trim();
      const validPaymentReference = /^\d{13,20}$/.test(paymentReference);
      return `<tr><td>${esc(x.ref)}</td><td>${esc(x.name)}<br><small>${esc(x.email)}</small></td><td>${esc(x.code)}</td><td>${x.check_in} to ${x.check_out}</td><td>${x.guests}</td><td>${P(x.total)}<br><small>Deposit ${P(x.deposit)}</small></td>
      <td><span class="tag ${x.status}">${x.status}</span></td><td>${esc(x.payment_status || 'Unpaid')}${paymentReference ? `<br><small>Ref: ${esc(paymentReference)}</small>` : ''}
      ${isAdmin && x.payment_status !== 'Paid' && ['Pending', 'Confirmed'].includes(x.status)
        ? validPaymentReference
          ? `<br><button class="btn sm" data-payment-id="${x.id}" data-payment-reference="${esc(paymentReference)}">Confirm payment</button>`
          : '<br><small class="payment-reference-required">A valid 13–20 digit GCash reference is required before confirmation.</small>'
        : ''}</td>
      <td>${esc(x.refund_status || 'Not Requested')}${x.refund_status === 'Requested' ? `<br><small>Amount ${P(x.deposit)}</small>` : ''}</td><td>
      ${isAdmin && x.status === 'Confirmed' && x.payment_status === 'Paid' ? `<button class="btn sm alt" data-id="${x.id}" data-s="Completed">Complete</button> ` : ''}
      ${isAdmin && ['Pending', 'Confirmed'].includes(x.status) ? `<button class="btn sm bad" data-id="${x.id}" data-s="Cancelled">Cancel</button> ` : ''}
      ${isAdmin && x.refund_status === 'Requested' ? `<button class="btn sm" data-refund-id="${x.id}">Mark refunded</button> <button class="btn sm bad" data-decline-refund-id="${x.id}">Decline refund</button>` : (isAdmin ? '' : 'Admin only')}</td></tr>`;
    }).join('');
  $('#av').innerHTML = j.rooms.map(x => {
    const dateBlocked = Number(x.date_blocked) === 1;
    const status = x.room_status !== 'Available'
      ? x.room_status
      : dateBlocked ? 'Blocked' : x.state === 'Pending' ? 'Held (pending)' : x.state ? 'Reserved' : 'Available';
    const dates = x.state ? `<small>${esc(x.check_in)} to ${esc(x.check_out)}</small>` : '';
    const unavailable = x.room_status !== 'Available' || dateBlocked || x.state;
    return `<div class="card">${esc(x.code)}<br><b class="${unavailable ? 'no' : 'ok'}">${status}</b>${dates}</div>`;
  }).join('');
  const mx = Math.max(1, ...j.revenue.map(x => +x.revenue));
  $('#rv').innerHTML = Object.keys(NAMES).map(k => { const x = j.revenue.find(y => y.type === k), v = x ? +x.revenue : 0;
    return `<p style="margin:6px 0">${NAMES[k]}: ${P(v)} (${x ? x.bookings : 0} bookings)</p><div class="bar" style="width:${v / mx * 100}%"></div>` }).join('');
}
$('#tb').addEventListener('click', async e => {
  const refundButton = e.target.closest('button[data-refund-id], button[data-decline-refund-id]');
  if (refundButton) {
    const decline = refundButton.hasAttribute('data-decline-refund-id');
    const action = decline ? 'decline_refund' : 'confirm_refund';
    const confirmation = decline
      ? 'Decline this refund request? Use this only after reviewing the payment and cancellation policy.'
      : 'Send the eligible deposit back through GCash first, then mark it refunded?';
    if (!window.confirm(confirmation)) return;
    refundButton.disabled = true;
    try {
      const refundId = decline ? refundButton.dataset.declineRefundId : refundButton.dataset.refundId;
      const response = await api(action, { id: +refundId });
      const result = await response.json();
      if (!response.ok) throw new Error(result.error || 'Unable to mark the refund complete.');
      await load();
    } catch (error) {
      window.alert(error instanceof TypeError ? 'Could not reach the refund service.' : error.message);
      refundButton.disabled = false;
    }
    return;
  }
  const paymentButton = e.target.closest('button[data-payment-id]');
  if (paymentButton) {
    openPaymentConfirm(paymentButton);
    return;
  }
  const b = e.target.closest('button[data-id]'); if (!b) return;
  const response = await api('status', { id: +b.dataset.id, status: b.dataset.s });
  const result = await response.json();
  if (!response.ok) showDashboardMessage(result.error || 'Unable to update reservation.');
  else await load();
});
$('#lo').onclick = async e => { e.preventDefault(); await api('logout', {}); location.href = 'login.php' };
load();
$('#availabilityDate').addEventListener('change', load);
if ($('#dashboardRefresh')) $('#dashboardRefresh').addEventListener('click', () => {
  load();
  loadChatSessions();
  loadRooms();
  loadSiteContent();
});
document.querySelectorAll('[data-reload]').forEach(button => button.addEventListener('click', () => {
  const target = button.dataset.reload;
  if (target === 'reservations' || target === 'availability' || target === 'revenue') load();
  else if (target === 'appearance') loadAppearance();
  else if (target === 'content') loadSiteContent();
  else if (target === 'rooms') loadRooms();
  else if (target === 'chat') {
    loadChatSessions();
    loadChatMessages();
  }
}));

const appearanceForm = $('#appearanceForm');
const appearancePreview = $('#appearancePreview');
function applyAppearancePreview() {
  const data = new FormData(appearanceForm);
  appearancePreview.style.background = data.get('background');
  appearancePreview.style.color = data.get('text');
  appearancePreview.style.fontFamily = `"${data.get('body_font')}", sans-serif`;
  appearancePreview.querySelector('h2').style.color = data.get('primary');
  appearancePreview.querySelector('h2').style.fontFamily = `"${data.get('heading_font')}", serif`;
  $('#previewButton').style.background = data.get('accent');
  $('#previewButton').style.color = data.get('primary');
}
async function loadAppearance() {
  if (!appearanceForm || !appearancePreview) return;
  const r = await api('appearance');
  if (!r.ok) return;
  const j = await r.json(), t = j.theme;
  ['primary','accent','background','text'].forEach(key => {
    const column = `${key}_color`;
    if (t[column]) appearanceForm.elements[key].value = t[column];
  });
  appearanceForm.elements.heading_font.value = t.heading_font;
  appearanceForm.elements.body_font.value = t.body_font;
  applyAppearancePreview();
}
if (appearanceForm && appearancePreview) {
  appearanceForm.addEventListener('input', applyAppearancePreview);
  appearanceForm.onsubmit = async e => {
    e.preventDefault();
    const data = Object.fromEntries(new FormData(appearanceForm));
    const r = await api('appearance', data);
    $('#appearanceStatus').textContent = r.ok ? 'Appearance published.' : 'Unable to publish appearance.';
  };
  $('#resetAppearance').onclick = () => {
    const defaults = { primary:'#33604C', accent:'#B26144', background:'#F4EDDD', text:'#262722', heading_font:'Playfair Display', body_font:'Lato' };
    Object.entries(defaults).forEach(([key,value]) => { appearanceForm.elements[key].value = value });
    applyAppearancePreview();
  };
  loadAppearance();
}

const siteContentForm = $('#siteContentForm');
async function loadSiteContent() {
  if (!siteContentForm) return;
  const response = await api('site_content');
  if (!response.ok) return;
  const result = await response.json();
  const content = result.content || {};
  ['booking_login_required','hero_title','hero_text','about_title','about_text','cancellation_policy'].forEach(key => {
    if (content[key] !== undefined && siteContentForm.elements[key]) siteContentForm.elements[key].value = content[key];
  });
}
if (siteContentForm) {
  siteContentForm.onsubmit = async event => {
    event.preventDefault();
    const response = await api('site_content', Object.fromEntries(new FormData(siteContentForm)));
    const result = await response.json().catch(() => ({}));
    $('#siteContentStatus').textContent = response.ok
      ? 'Landing page content published.'
      : (result.error || 'Unable to publish landing page content.');
  };
  loadSiteContent();
}

const roomForm = $('#roomForm');
const roomBlockForm = $('#roomBlockForm');
const roomBlockList = $('#roomBlockList');
const roomList = $('#roomList');
let managedRooms = [];
async function loadRooms() {
  if (!roomForm) return;
  try {
    const response = await api('rooms');
    const result = await response.json().catch(() => ({}));
    if (!response.ok) {
      roomList.textContent = result.error || 'Unable to load rooms.';
      return;
    }
    managedRooms = result.rooms || [];
    roomList.innerHTML = '<table><tr><th>Code</th><th>Type</th><th>Status</th><th>Beds</th><th>Amenities</th><th>Action</th></tr>' +
      managedRooms.map(room => `<tr><td>${esc(room.code)}</td><td>${esc(room.type)}</td><td>${esc(room.status)}</td>
        <td>${room.beds ? esc(room.beds) : '—'}</td><td>${esc(room.amenities || '—')}</td>
        <td><button type="button" class="btn sm alt" data-edit-room="${room.id}">Edit</button></td></tr>`).join('') +
      '</table>';
    const roomSelect = roomBlockForm && roomBlockForm.elements.room_id;
    if (roomSelect) {
      const selected = roomSelect.value;
      roomSelect.innerHTML = '<option value="">Choose a room</option>' +
        managedRooms.map(room => `<option value="${room.id}">${esc(room.code)}</option>`).join('');
      roomSelect.value = selected;
    }
  } catch (error) {
    roomList.textContent = error instanceof TypeError ? 'Could not reach the room service.' : error.message;
  }
}
if (roomForm) {
  roomForm.onsubmit = async event => {
    event.preventDefault();
    try {
      const response = await api('rooms', Object.fromEntries(new FormData(roomForm)));
      const result = await response.json().catch(() => ({}));
      if (!response.ok) {
        window.alert(result.error || 'Unable to save room.');
        return;
      }
      roomForm.reset();
      roomForm.elements.id.value = '';
      await loadRooms();
      await load();
    } catch (error) {
      window.alert(error instanceof TypeError ? 'Could not reach the room service.' : error.message);
    }
  };
  roomList.addEventListener('click', event => {
    const button = event.target.closest('[data-edit-room]');
    if (!button) return;
    const room = managedRooms.find(item => String(item.id) === button.dataset.editRoom);
    if (!room) return;
    roomForm.elements.id.value = room.id;
    roomForm.elements.code.value = room.code;
    roomForm.elements.type.value = room.type;
    roomForm.elements.status.value = room.status;
    roomForm.elements.beds.value = room.beds || '';
    roomForm.elements.amenities.value = room.amenities || '';
  });
  loadRooms();
}

async function loadRoomBlocks() {
  if (!roomBlockList) return;
  try {
    const response = await api('room_blocks');
    const result = await response.json().catch(() => ({}));
    if (!response.ok) {
      roomBlockList.textContent = result.error || 'Unable to load room date blocks.';
      return;
    }
    roomBlockList.innerHTML = '<table><tr><th>Room</th><th>Blocked dates</th><th>Reason</th><th>Action</th></tr>' +
      (result.blocks || []).map(block => `<tr><td>${esc(block.code)}</td><td>${esc(block.block_from)} to ${esc(block.block_until)}</td>
        <td>${esc(block.reason || '—')}</td><td><button type="button" class="btn sm bad" data-delete-room-block="${block.id}">Remove block</button></td></tr>`).join('') +
      '</table>';
  } catch (error) {
    roomBlockList.textContent = error instanceof TypeError ? 'Could not reach the room service.' : error.message;
  }
}
if (roomBlockForm) {
  roomBlockForm.onsubmit = async event => {
    event.preventDefault();
    const status = $('#roomBlockStatus');
    try {
      const response = await api('room_blocks', Object.fromEntries(new FormData(roomBlockForm)));
      const result = await response.json().catch(() => ({}));
      status.textContent = response.ok ? 'Room dates blocked.' : (result.error || 'Unable to block room dates.');
      if (response.ok) {
        const selectedRoom = roomBlockForm.elements.room_id.value;
        roomBlockForm.reset();
        roomBlockForm.elements.room_id.value = selectedRoom;
        await loadRoomBlocks();
        await load();
      }
    } catch (error) {
      status.textContent = error instanceof TypeError ? 'Could not reach the room service.' : error.message;
    }
  };
  roomBlockList.addEventListener('click', async event => {
    const button = event.target.closest('[data-delete-room-block]');
    if (!button || !window.confirm('Remove this date block and make these dates available again?')) return;
    button.disabled = true;
    try {
      const response = await api('room_blocks', { delete_id: button.dataset.deleteRoomBlock });
      const result = await response.json().catch(() => ({}));
      $('#roomBlockStatus').textContent = response.ok ? 'Date block removed.' : (result.error || 'Unable to remove date block.');
      if (response.ok) {
        await loadRoomBlocks();
        await load();
      } else button.disabled = false;
    } catch (error) {
      $('#roomBlockStatus').textContent = error instanceof TypeError ? 'Could not reach the room service.' : error.message;
      button.disabled = false;
    }
  });
  loadRoomBlocks();
}

async function submitAccountAction(form, action, statusId) {
  const data = Object.fromEntries(new FormData(form));
  const r = await api(action, data);
  const j = await r.json().catch(() => ({}));
  $(statusId).textContent = r.ok ? 'Account updated.' : (j.error || 'Unable to update account.');
  if (r.ok) form.reset();
  return r.ok;
}

changeStaffForm.onsubmit = async e => {
  e.preventDefault();
  await submitAccountAction(e.currentTarget, 'change_staff_password', '#changeStaffStatus');
};

let activeChatSession = 0, chatTimer = null;
async function loadChatSessions() {
  const r = await api('chat_sessions');
  if (!r.ok) return;
  const j = await r.json();
  $('#chatSessions').innerHTML = j.sessions
    .filter(s => s.last_message)
    .map(s => `
    <button type="button" data-chat-session="${s.id}" class="${s.id === activeChatSession ? 'active' : ''}">
      <b>${esc(s.guest_name || 'Guest')}</b>
      <small>${esc(s.last_message)}</small>
    </button>`).join('') || '<p class="lead">No conversations yet.</p>';
}
async function loadChatMessages() {
  if (!activeChatSession) return;
  const r = await api('chat_messages&session_id=' + activeChatSession);
  if (!r.ok) return;
  const j = await r.json();
  const box = $('#chatAdminMessages');
  box.replaceChildren();
  j.messages.forEach(message => {
    const bubble = document.createElement('div');
    bubble.className = `help-message ${message.sender}`;
    const content = document.createElement('div');
    content.className = 'help-message-content';
    content.textContent = message.message;
    bubble.append(content);
    const sentAt = new Date(String(message.created_at).replace(' ', 'T'));
    const meta = document.createElement('div');
    meta.className = 'help-message-meta';
    if (!Number.isNaN(sentAt.getTime())) {
      const time = document.createElement('time');
      time.className = 'help-message-time';
      time.dateTime = sentAt.toISOString();
      time.textContent = chatTime(message.created_at);
      meta.append(time);
    }
    if (message.sender === 'staff') {
      const unsend = document.createElement('button');
      unsend.type = 'button';
      unsend.className = 'help-message-unsend';
      unsend.dataset.adminUnsendId = String(message.id);
      unsend.textContent = 'Unsend';
      unsend.setAttribute('aria-label', 'Unsend this staff reply');
      meta.append(unsend);
    }
    if (meta.childElementCount) bubble.append(meta);
    box.append(bubble);
  });
  box.scrollTop = box.scrollHeight;
}
$('#chatAdminMessages').addEventListener('click', async event => {
  const button = event.target.closest('button[data-admin-unsend-id]');
  if (!button || !window.confirm('Unsend this reply for everyone in the conversation?')) return;
  button.disabled = true;
  $('#chatAdminStatus').textContent = '';
  try {
    const response = await api('chat_messages', {
      session_id: activeChatSession,
      unsend_id: Number(button.dataset.adminUnsendId)
    });
    const result = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(result.error || 'Unable to unsend this reply.');
    $('#chatAdminStatus').textContent = 'Reply unsent.';
    await loadChatMessages();
    await loadChatSessions();
  } catch (error) {
    $('#chatAdminStatus').textContent = error instanceof TypeError
      ? 'Could not reach the help desk. Please try again.'
      : error.message;
    button.disabled = false;
  }
});
$('#chatSessions').onclick = e => {
  const button = e.target.closest('[data-chat-session]');
  if (!button) return;
  activeChatSession = +button.dataset.chatSession;
  $('#chatSessions').querySelectorAll('button').forEach(x => x.classList.toggle('active', +x.dataset.chatSession === activeChatSession));
  loadChatMessages();
};
$('#chatAdminForm').onsubmit = async e => {
  e.preventDefault();
  if (!activeChatSession) return;
  const input = e.currentTarget.elements.message;
  if (!input.value.trim()) return;
  await api('chat_messages', { session_id: activeChatSession, message: input.value.trim() });
  input.value = '';
  loadChatMessages();
  loadChatSessions();
};
loadChatSessions();
chatTimer = setInterval(() => { loadChatSessions(); loadChatMessages(); }, 4000);
