  const navBurger = document.querySelector('nav .nav-burger');
  const navLinks = document.querySelector('nav .nav-links');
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
    navLinks.querySelectorAll('.nav-action, .help-toggle').forEach(button => button.addEventListener('click', closeNavigation));
    document.addEventListener('click', event => {
      if (!navLinks.contains(event.target) && !navBurger.contains(event.target)) closeNavigation();
    });
    document.addEventListener('keydown', event => {
      if (event.key === 'Escape') closeNavigation();
    });
  }

  const mainContent = document.querySelector('main');
  function updateSelectedNavigation(id) {
    navLinks.querySelectorAll('a[href^="#"]').forEach(link => {
      if (link.getAttribute('href') === `#${id}`) link.setAttribute('aria-current', 'page');
      else link.removeAttribute('aria-current');
    });
  }
  function syncSelectedNavigation() {
    const id = location.hash.slice(1);
    const target = id && document.getElementById(id);
    updateSelectedNavigation(target && mainContent && mainContent.contains(target) ? id : '');
  }
  window.addEventListener('hashchange', syncSelectedNavigation);
  syncSelectedNavigation();

  const $ = s => document.querySelector(s), P = n => '₱' + Number(n).toLocaleString('en-PH');
  const f = $('#bk'), el = f.elements, tc = $('#tc');
  let currentStep = 0, lastQuote = null;
  let quoteRequest = 0;
  let guestCsrf = '';
  const bookingAccess = $('#bookingAccess');
  const bookingAccessStatus = $('#bookingAccessStatus');
  const today = () => {
    const now = new Date();
    const pad = value => String(value).padStart(2, '0');
    return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
  };
  const addDays = (value, days) => {
    const date = new Date(`${value}T00:00:00Z`);
    date.setUTCDate(date.getUTCDate() + days);
    return date.toISOString().slice(0, 10);
  };
  const minimumCheckOut = () => addDays(el.check_in.value, 1);
  const updateCheckOutMinimum = () => {
    if (!el.check_in.value || !el.check_in.validity.valid) {
      el.check_out.min = '';
      return;
    }
    el.check_out.min = minimumCheckOut();
    if (el.check_out.value < el.check_out.min) el.check_out.value = el.check_out.min;
  };
  const setError = message => {
    $('#er').textContent = message;
  };
  el.check_in.min = today();
  el.check_in.value = el.check_in.min;
  el.check_out.min = addDays(el.check_in.value, 1);
  el.check_out.value = el.check_out.min;

  const data = () => ({ type: el.type.value, check_in: el.check_in.value, check_out: el.check_out.value, guests: +el.guests.value });
  let t;
  async function quote() {
    const request = ++quoteRequest;
    const s = $('#sum');
    lastQuote = null;
    setError('');
    if (!el.check_in.value || !el.check_out.value || el.check_out.value <= el.check_in.value) {
      s.innerHTML = '<p class="no">Check-out must be at least one day after check-in.</p>';
      return;
    }
    try {
      const r = await fetch('api.php?action=quote&' + new URLSearchParams(data())), j = await r.json();
      if (request !== quoteRequest) return;
      if (!r.ok) { lastQuote = null; return s.innerHTML = `<p class="no">${j.error}</p>`; }
      lastQuote = j;
      s.innerHTML = j.available
        ? `<p class="ok">Available: ${j.unit}</p>
          <dl class="summary-list">
            <div><dt>Stay</dt><dd>${j.nights} night(s)</dd></div>
            ${j.extra ? `<div><dt>Extra guest</dt><dd>${P(j.extra)} / night</dd></div>` : ''}
            <div><dt>Room total</dt><dd>${P(j.total)}</dd></div>
            <div><dt>Downpayment</dt><dd>${P(j.deposit)} (50%)</dd></div>
          </dl>`
        : '<p class="no">No unit is free for those dates. Try other dates.</p>';
    } catch (e) {
      if (request === quoteRequest) s.innerHTML = '<p class="no">Cannot reach the server.</p>';
    }
  }
  ['type', 'guests', 'check_in', 'check_out'].forEach(n => el[n].addEventListener('input', () => {
    if (n === 'check_in') updateCheckOutMinimum();
    lastQuote = null;
    quoteRequest++;
    clearTimeout(t);
    t = setTimeout(quote, 250);
  }));
  el.check_in.addEventListener('change', updateCheckOutMinimum);
  quote();

  const availabilityMonth = $('#availabilityMonth');
  const availabilityCalendar = $('#availabilityCalendar');
  const availabilityStatus = $('#availabilityStatus');
  const availabilityModal = $('#availabilityModal');
  const availabilityOpen = $('#availabilityOpen');
  const availabilityClose = $('#availabilityClose');
  let availabilityRequest = 0;
  availabilityMonth.value = today().slice(0, 7);
  async function loadAvailability() {
    const month = availabilityMonth.value;
    if (!month) return;
    const request = ++availabilityRequest;
    availabilityStatus.textContent = 'Loading room availability...';
    availabilityCalendar.replaceChildren();
    try {
      const response = await fetch(`api.php?action=availability&month=${encodeURIComponent(month)}`, { cache: 'no-store' });
      const result = await response.json();
      if (request !== availabilityRequest) return;
      if (!response.ok) throw new Error(result.error || 'Unable to load room availability.');

      ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].forEach(name => {
        const heading = document.createElement('div');
        heading.className = 'availability-weekday';
        heading.textContent = name;
        availabilityCalendar.append(heading);
      });
      const firstDay = new Date(`${month}-01T00:00:00Z`).getUTCDay();
      const leadingDays = (firstDay + 6) % 7;
      for (let i = 0; i < leadingDays; i++) {
        const empty = document.createElement('div');
        empty.className = 'availability-empty';
        empty.setAttribute('aria-hidden', 'true');
        availabilityCalendar.append(empty);
      }

      result.days.forEach(day => {
        const card = document.createElement('article');
        card.className = 'availability-day';
        const dayTitle = document.createElement('h3');
        dayTitle.textContent = new Date(`${day.date}T00:00:00Z`).toLocaleDateString('en-US', {
          weekday: 'short', month: 'short', day: 'numeric', timeZone: 'UTC'
        });
        card.append(dayTitle);
        const roomList = document.createElement('div');
        roomList.className = 'availability-room-list';
        day.rooms.forEach(room => {
          const item = document.createElement('div');
          const state = day.past ? 'Past' : room.booked ? 'Booked' : room.available ? 'Available' : 'Unavailable';
          item.className = `availability-room ${state.toLowerCase()}`;
          const code = document.createElement('span');
          code.className = 'availability-room-code';
          code.textContent = room.code;
          const label = document.createElement('span');
          label.className = 'availability-room-state';
          label.textContent = state;
          item.append(code, label);
          roomList.append(item);
        });
        card.append(roomList);
        availabilityCalendar.append(card);
      });
      availabilityStatus.textContent = `Showing availability for ${new Date(`${month}-01T00:00:00Z`).toLocaleDateString('en-US', {
        month: 'long', year: 'numeric', timeZone: 'UTC'
      })}. Check-in dates are occupied through the day before check-out.`;
    } catch (error) {
      if (request !== availabilityRequest) return;
      availabilityStatus.textContent = error instanceof TypeError
        ? 'Could not reach the availability service. Please try again.'
        : error.message;
    }
  }
  const shiftAvailabilityMonth = offset => {
    const [year, month] = availabilityMonth.value.split('-').map(Number);
    availabilityMonth.value = new Date(Date.UTC(year, month - 1 + offset, 1)).toISOString().slice(0, 7);
    loadAvailability();
  };
  $('#availabilityPrev').addEventListener('click', () => shiftAvailabilityMonth(-1));
  $('#availabilityNext').addEventListener('click', () => shiftAvailabilityMonth(1));
  $('#availabilityRefresh').addEventListener('click', loadAvailability);
  availabilityMonth.addEventListener('change', loadAvailability);
  const closeAvailability = (restoreFocus = true) => {
    availabilityModal.classList.remove('open');
    availabilityModal.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('modal-open');
    if (restoreFocus) availabilityOpen.focus();
  };
  availabilityOpen.addEventListener('click', () => {
    availabilityModal.classList.add('open');
    availabilityModal.setAttribute('aria-hidden', 'false');
    document.body.classList.add('modal-open');
    availabilityClose.focus();
    loadAvailability();
  });
  availabilityClose.addEventListener('click', closeAvailability);
  navLinks.addEventListener('click', event => {
    const item = event.target.closest('a, button');
    if (item && item !== availabilityOpen && availabilityModal.classList.contains('open')) {
      closeAvailability(false);
    }
  });
  availabilityModal.addEventListener('click', event => {
    if (event.target === availabilityModal) closeAvailability();
  });
  document.addEventListener('keydown', event => {
    if (!availabilityModal.classList.contains('open')) return;
    if (event.key === 'Escape') {
      closeAvailability();
    } else if (event.key === 'Tab') {
      const focusable = availabilityModal.querySelectorAll('button:not([disabled]), input:not([disabled])');
      const first = focusable[0];
      const last = focusable[focusable.length - 1];
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
      }
    }
  });

  const showStep = step => {
    currentStep = step;
    document.querySelectorAll('[data-step]').forEach(panel => {
      panel.hidden = Number(panel.dataset.step) !== step;
    });
    document.querySelectorAll('[data-step-indicator]').forEach((item, index) => {
      item.classList.toggle('active', index === step);
      item.classList.toggle('complete', index < step);
    });
  };

  document.querySelectorAll('[data-next]').forEach(button => {
    button.addEventListener('click', () => {
      const step = Number(button.dataset.next);
      if (step === 1) {
        if (!el.check_in.value || !el.check_out.value || !el.guests.value) {
          setError('Please complete your dates and guest count.');
          showStep(0);
          return;
        }
        if (!el.check_in.validity.valid) {
          setError('Check-in cannot be in the past. Choose a valid date.');
          showStep(0);
          el.check_in.focus();
          return;
        }
        if (el.check_out.value < minimumCheckOut()) {
          setError('Check-out must be at least one day after check-in.');
          showStep(0);
          el.check_out.focus();
          return;
        }
      }
      if (step === 2 && (!lastQuote || !lastQuote.available)) {
        setError('Please wait for the price check or choose dates and a room that are available.');
        showStep(1);
        return;
      }
      setError('');
      showStep(step);
    });
  });
  document.querySelectorAll('[data-back]').forEach(button => {
    button.addEventListener('click', () => showStep(Number(button.dataset.back)));
  });

  f.addEventListener('submit', async e => {
    e.preventDefault();
    if (!guestCsrf) {
      f.hidden = true;
      bookingAccess.hidden = false;
      bookingAccessStatus.textContent = 'Sign in to continue to booking.';
      return;
    }
    if (!el.name.value.trim()) {
      setError('Please enter your full name.');
      return;
    }
    if (!el.email.checkValidity()) {
      setError('Please enter a valid email address.');
      return;
    }
    const enteredPhone = el.phone.value.trim().replace(/[\s().-]/g, '');
    const phone = enteredPhone.startsWith('+63') ? `0${enteredPhone.slice(3)}` : enteredPhone;
    if (!/^09\d{9}$/.test(phone)) {
      setError('Enter a complete Philippine mobile number, such as 09774159086.');
      el.phone.focus();
      return;
    }
    if (!el.accepted.checked) {
      setError('Please accept the terms and conditions.');
      tc.classList.add('open');
      return;
    }
    if (!lastQuote || !lastQuote.available) {
      setError('This selection is no longer available. Please review your dates.');
      showStep(0);
      return;
    }
    const body = { ...data(), phone, accepted: el.accepted.checked };
    try {
      const r = await fetch('api.php?action=book', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': guestCsrf },
        body: JSON.stringify(body)
      });
      const j = await r.json();
      if (!r.ok) {
        if (r.status === 401) {
          f.hidden = true;
          bookingAccess.hidden = false;
          bookingAccessStatus.textContent = j.error || 'Sign in to continue to booking.';
          return;
        }
        return setError(j.error || 'Unable to complete your reservation.');
      }
      f.hidden = true; const d = $('#done'); d.hidden = false;
      d.innerHTML = `<h2>Reservation received</h2><p>Reference <b></b>. We reserved <b>${j.unit}</b> from ${body.check_in} (2:00 PM) to ${body.check_out} (12:00 NN).</p>
        <p>Total ${P(j.total)}. Scan the GCash QR and pay the downpayment of <b>${P(j.deposit)}</b>. Enter your GCash transaction reference in My bookings. Staff will verify payment before confirming your reservation.</p>
        <img class="payment-qr" src="images/gcash-qr.png" alt="Bella Vista GCash payment QR code">
        <p><a class="btn" href="#myBookings">Go to My bookings</a></p>`;
      d.querySelector('b').textContent = j.ref;
      bookingsSection.hidden = false;
      await loadBookings();
      loadAvailability();
    } catch (e) { setError('Cannot reach the server.') }
  });
  $('#tcLink').onclick = e => { e.preventDefault(); tc.classList.add('open') };
  $('#tcClose').onclick = () => tc.classList.remove('open');
  document.querySelectorAll('[data-room]').forEach(a => a.addEventListener('click', () => { el.type.value = a.dataset.room; quote(); }));

  document.querySelectorAll('[data-room-details-toggle]').forEach(button => {
    button.addEventListener('click', () => {
      const panel = document.getElementById(button.getAttribute('aria-controls'));
      if (!panel) return;
      const open = panel.hidden;
      panel.hidden = !open;
      button.setAttribute('aria-expanded', String(open));
      button.textContent = open ? 'Hide room details' : "What's included?";
    });
  });
  function renderRoomDetails(rooms) {
    document.querySelectorAll('[data-room-details]').forEach(panel => {
      const units = rooms.filter(room => room.type === panel.dataset.roomDetails);
      panel.replaceChildren();
      const configuredUnits = units.filter(room => Number(room.beds) > 0 || String(room.amenities || '').trim());
      if (!configuredUnits.length) {
        panel.textContent = "Room details haven't been added yet.";
        return;
      }
      configuredUnits.forEach(room => {
        const unit = document.createElement('div');
        unit.className = 'room-detail-unit';
        const heading = document.createElement('h4');
        heading.textContent = room.code;
        unit.append(heading);
        if (Number(room.beds) > 0) {
          const beds = document.createElement('p');
          const count = Number(room.beds);
          beds.textContent = `${count} ${count === 1 ? 'bed' : 'beds'}`;
          unit.append(beds);
        }
        const amenities = String(room.amenities || '').split(/[,\n;]+/).map(item => item.trim()).filter(Boolean);
        if (amenities.length) {
          const list = document.createElement('ul');
          amenities.forEach(amenity => {
            const item = document.createElement('li');
            item.textContent = amenity;
            list.append(item);
          });
          unit.append(list);
        }
        panel.append(unit);
      });
    });
  }
  const galleryModal = $('#galleryModal');
  const galleryModalImage = $('#galleryModalImage');
  const galleryModalCaption = $('#galleryModalCaption');
  const galleryPhotoCount = $('#galleryPhotoCount');
  const galleryThumbnails = $('#galleryThumbnails');
  const galleryClose = $('#galleryClose');
  const galleryPrevious = $('#galleryPrevious');
  const galleryNext = $('#galleryNext');
  const galleryButtons = Array.from(document.querySelectorAll('.gallery-image'));
  let galleryTrigger = null;
  let currentGalleryIndex = 0;
  const galleryThumbnailButtons = galleryButtons.map((button, index) => {
    const image = button.querySelector('img');
    const thumbnail = document.createElement('button');
    thumbnail.type = 'button';
    thumbnail.className = 'gallery-thumbnail';
    thumbnail.setAttribute('aria-label', `View ${button.querySelector('span').textContent}`);
    const thumbnailImage = document.createElement('img');
    thumbnailImage.src = image.src;
    thumbnailImage.alt = '';
    thumbnail.append(thumbnailImage);
    thumbnail.addEventListener('click', () => showGalleryImage(index));
    galleryThumbnails.append(thumbnail);
    return thumbnail;
  });
  function showGalleryImage(index) {
    currentGalleryIndex = (index + galleryButtons.length) % galleryButtons.length;
    const button = galleryButtons[currentGalleryIndex];
    const image = button.querySelector('img');
    galleryModalImage.src = image.currentSrc || image.src;
    galleryModalImage.alt = image.alt;
    galleryModalCaption.textContent = button.querySelector('span').textContent;
    galleryPhotoCount.textContent = `${currentGalleryIndex + 1} of ${galleryButtons.length}`;
    galleryThumbnailButtons.forEach((thumbnail, thumbnailIndex) => {
      thumbnail.classList.toggle('active', thumbnailIndex === currentGalleryIndex);
      thumbnail.setAttribute('aria-current', thumbnailIndex === currentGalleryIndex ? 'true' : 'false');
    });
  }
  function openGallery(index, trigger) {
    galleryTrigger = trigger;
    showGalleryImage(index);
    galleryModal.classList.add('open');
    galleryModal.setAttribute('aria-hidden', 'false');
    document.body.classList.add('modal-open');
    galleryClose.focus();
  }
  function closeGallery() {
    galleryModal.classList.remove('open');
    galleryModal.setAttribute('aria-hidden', 'true');
    if (!document.querySelector('.modal.open')) document.body.classList.remove('modal-open');
    if (galleryTrigger) galleryTrigger.focus();
  }
  galleryButtons.forEach((button, index) => {
    button.addEventListener('click', () => openGallery(index, button));
  });
  galleryClose.addEventListener('click', closeGallery);
  galleryPrevious.addEventListener('click', () => showGalleryImage(currentGalleryIndex - 1));
  galleryNext.addEventListener('click', () => showGalleryImage(currentGalleryIndex + 1));
  galleryModal.addEventListener('click', event => {
    if (event.target === galleryModal) closeGallery();
  });
  document.addEventListener('keydown', event => {
    if (!galleryModal.classList.contains('open')) return;
    if (event.key === 'Escape') closeGallery();
    else if (event.key === 'ArrowLeft') showGalleryImage(currentGalleryIndex - 1);
    else if (event.key === 'ArrowRight') showGalleryImage(currentGalleryIndex + 1);
    else if (event.key === 'Tab') {
      const focusable = galleryModal.querySelectorAll('button:not([disabled])');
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

  async function loadAppearance() {
    try {
      const contentResponse = await fetch('api.php?action=site_content');
      if (contentResponse.ok) {
        const content = await contentResponse.json();
        if (content.hero_title) $('#heroTitle').textContent = content.hero_title;
        if (content.hero_text) $('#heroText').textContent = content.hero_text;
        if (content.about_title) $('#aboutTitle').textContent = content.about_title;
        if (content.about_text) $('#aboutText').textContent = content.about_text;
        if (Array.isArray(content.room_details)) renderRoomDetails(content.room_details);
        if (content.cancellation_policy) {
          $('#cancellationPolicyText').textContent = content.cancellation_policy;
        }
        document.documentElement.dataset.loginRequired = content.booking_login_required === '1' ? 'required' : 'optional';
      }
      const r = await fetch('api.php?action=theme');
      if (!r.ok) return;
      const t = await r.json();
      document.documentElement.style.setProperty('--pine', t.primary);
      document.documentElement.style.setProperty('--pine2', t.primary);
      document.documentElement.style.setProperty('--h1', t.primary);
      document.documentElement.style.setProperty('--h2', t.primary);
      document.documentElement.style.setProperty('--clay', t.accent);
      if (document.documentElement.dataset.theme !== 'night') {
        document.documentElement.style.setProperty('--bg', t.background);
        document.documentElement.style.setProperty('--tx', t.text);
      }
      document.body.style.fontFamily = `"${t.body_font}", system-ui, sans-serif`;
      document.querySelectorAll('h1,h2,h3').forEach(node => { node.style.fontFamily = `"${t.heading_font}", Georgia, serif`; });
      document.documentElement.style.setProperty('--bv-primary', t.primary);
      document.documentElement.style.setProperty('--bv-accent', t.accent);
      document.documentElement.style.setProperty('--bv-background', t.background);
      document.documentElement.style.setProperty('--bv-text', t.text);
      document.documentElement.style.setProperty('--bv-heading-font', `"${t.heading_font}", Georgia, serif`);
      document.documentElement.style.setProperty('--bv-body-font', `"${t.body_font}", system-ui, sans-serif`);
    } catch (e) {}
  }
  loadAppearance();

  const helpToggle = $('#helpToggle'), helpPanel = $('#helpPanel'), helpMessages = $('#helpMessages'), helpForm = $('#helpForm'), helpStatus = $('#helpStatus');
  let chatKey = '';
  if (helpToggle && helpPanel && helpMessages && helpForm) {
  try { chatKey = localStorage.getItem('bv_chat_key') || ''; } catch (e) {}
  if (!chatKey) {
    const bytes = new Uint32Array(4);
    crypto.getRandomValues(bytes);
    chatKey = Array.from(bytes, x => x.toString(36)).join('').slice(0, 32);
    try { localStorage.setItem('bv_chat_key', chatKey); } catch (e) {}
  }

  const showHelpStatus = message => {
    helpStatus.textContent = message;
    helpStatus.hidden = !message;
  };
  const renderMessages = messages => {
    helpMessages.replaceChildren();
    if (!messages.length) {
      const greeting = document.createElement('div');
      greeting.className = 'help-message staff';
      greeting.textContent = 'Hello! How can we help you?';
      helpMessages.append(greeting);
    }
    messages.forEach(message => {
      const sender = message.sender === 'guest' ? 'guest' : 'staff';
      const bubble = document.createElement('div');
      bubble.className = `help-message ${sender}`;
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
        time.textContent = sentAt.toLocaleTimeString('en-PH', { hour: 'numeric', minute: '2-digit' });
        meta.append(time);
      }
      const messageId = Number(message.id);
      if (sender === 'guest' && Number.isInteger(messageId) && messageId > 0) {
        const unsend = document.createElement('button');
        unsend.type = 'button';
        unsend.className = 'help-message-unsend';
        unsend.dataset.unsendId = String(messageId);
        unsend.textContent = 'Unsend';
        meta.append(unsend);
      }
      if (meta.childElementCount) bubble.append(meta);
      helpMessages.append(bubble);
    });
    helpMessages.scrollTop = helpMessages.scrollHeight;
  };
  async function pollChat(initial = false) {
    try {
      const r = await fetch(`api.php?action=chat&key=${encodeURIComponent(chatKey)}&name=${encodeURIComponent(helpForm.elements.name.value)}`);
      if (!r.ok) {
        if (initial) showHelpStatus(`Help desk server error (HTTP ${r.status}). Check the PHP/MySQL setup.`);
        return;
      }
      const j = await r.json();
      showHelpStatus('');
      renderMessages(j.messages || []);
    } catch (e) {
      if (initial) {
        const message = location.protocol === 'file:'
          ? 'Open this site through Laragon (for example, http://localhost/bella-vista2) so PHP can run.'
          : 'Help desk is unavailable. Check that the site server and database are running, then try again.';
        showHelpStatus(message);
      }
    }
  }
  helpMessages.addEventListener('click', async event => {
    const button = event.target.closest('button[data-unsend-id]');
    if (!button || !window.confirm('Unsend this message for everyone in the conversation?')) return;
    button.disabled = true;
    showHelpStatus('');
    try {
      const r = await fetch(`api.php?action=chat&key=${encodeURIComponent(chatKey)}&name=${encodeURIComponent(helpForm.elements.name.value)}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ unsend_id: Number(button.dataset.unsendId) })
      });
      const result = await r.json();
      if (!r.ok) throw new Error(result.error || 'Unable to unsend this message.');
      await pollChat();
    } catch (error) {
      showHelpStatus(error instanceof TypeError ? 'Could not reach the help desk. Please try again.' : error.message);
      button.disabled = false;
    }
  });
  helpToggle.onclick = () => {
    const open = helpPanel.hidden;
    helpPanel.hidden = !open;
    helpToggle.setAttribute('aria-expanded', String(open));
    helpToggle.setAttribute('aria-label', open ? 'Close help desk' : 'Open help desk');
    if (open) { pollChat(true); if (!helpPanel._timer) helpPanel._timer = setInterval(pollChat, 4000); }
  };
  $('#helpClose').onclick = () => {
    helpPanel.hidden = true;
    helpToggle.setAttribute('aria-expanded', 'false');
    helpToggle.setAttribute('aria-label', 'Open help desk');
    if (helpPanel._timer) { clearInterval(helpPanel._timer); helpPanel._timer = null; }
  };
  helpForm.onsubmit = async e => {
    e.preventDefault();
    const message = helpForm.elements.message.value.trim();
    if (!message) return;
    try {
      const r = await fetch(`api.php?action=chat&key=${encodeURIComponent(chatKey)}&name=${encodeURIComponent(helpForm.elements.name.value)}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ message })
      });
      if (!r.ok) {
        const error = await r.json().catch(() => ({}));
        throw new Error(error.error || `Message could not be sent (${r.status}).`);
      }
      helpForm.elements.message.value = '';
      showHelpStatus('');
      pollChat();
    } catch (e) {
      showHelpStatus(e.message);
    }
  };
  }

  const accountLink = $('#accountLink');
  const guestDashboard = $('#guestDashboard');
  const guestDashboardLink = $('#guestDashboardLink');
  const dashboardGuestName = $('#dashboardGuestName');
  const dashboardGuestEmail = $('#dashboardGuestEmail');
  const dashboardBookingsLink = $('#dashboardBookingsLink');
  const myBookingsLink = $('#myBookingsLink');
  const accountSettingsLink = $('#accountSettingsLink');
  const guestLogout = $('#guestLogout');
  const accountSettings = $('#accountSettings');
  const accountSettingsClose = $('#accountSettingsClose');
  const accountSettingsGuestName = $('#accountSettingsGuestName');
  const accountSettingsGuestEmail = $('#accountSettingsGuestEmail');
  const accountSettingsAvatar = $('#accountSettingsAvatar');
  const accountSettingsTabs = accountSettings.querySelectorAll('[data-account-settings-tab]');
  const accountSettingsPanels = accountSettings.querySelectorAll('[data-account-settings-panel]');
  const guestProfileForm = $('#guestProfileForm');
  const guestProfileStatus = $('#guestProfileStatus');
  const changePasswordForm = $('#changePasswordForm');
  const changePasswordStatus = $('#changePasswordStatus');
  const bookingsSection = $('#myBookings');
  const bookingsStatus = $('#bookingsStatus');
  const bookingsList = $('#bookingsList');
  const refreshBookings = $('#refreshBookings');
  function displayGuestProfile(user) {
    const name = user.name || '';
    const email = user.email || '';
    dashboardGuestName.textContent = name;
    dashboardGuestEmail.textContent = email;
    accountSettingsGuestName.textContent = name;
    accountSettingsGuestEmail.textContent = email;
    accountSettingsAvatar.textContent = Array.from(name)[0]?.toUpperCase() || 'G';
    guestProfileForm.elements.username.value = user.username || '';
    guestProfileForm.elements.first_name.value = user.first_name || '';
    guestProfileForm.elements.middle_name.value = user.middle_name || '';
    guestProfileForm.elements.last_name.value = user.last_name || '';
    guestProfileForm.elements.email.value = email;
    el.name.value = name;
    el.email.value = email;
    helpForm.elements.name.value = name;
    chatKey = 'guest_' + Array.from(email)
      .map(character => character.charCodeAt(0).toString(16))
      .join('')
      .slice(0, 48);
  }
  let accountSettingsTrigger = null;
  function openAccountSettings(trigger) {
    accountSettingsTrigger = trigger;
    accountSettings.classList.add('open');
    accountSettings.setAttribute('aria-hidden', 'false');
    document.body.classList.add('modal-open');
    if (accountSettings.querySelector('[data-account-settings-tab="security"]').getAttribute('aria-current') === 'page') {
      changePasswordForm.elements.current_password.focus();
    } else {
      accountSettings.querySelector('[data-account-settings-tab="account"]').focus();
    }
  }
  function closeAccountSettings() {
    accountSettings.classList.remove('open');
    accountSettings.setAttribute('aria-hidden', 'true');
    if (!document.querySelector('.modal.open')) document.body.classList.remove('modal-open');
    if (accountSettingsTrigger) accountSettingsTrigger.focus();
  }
  document.querySelectorAll('a[href="#accountSettings"]').forEach(link => {
    link.addEventListener('click', event => {
      event.preventDefault();
      openAccountSettings(link);
    });
  });
  accountSettingsTabs.forEach(tab => {
    tab.addEventListener('click', () => {
      const selectedTab = tab.dataset.accountSettingsTab;
      accountSettingsTabs.forEach(item => {
        if (item === tab) item.setAttribute('aria-current', 'page');
        else item.removeAttribute('aria-current');
      });
      accountSettingsPanels.forEach(panel => {
        panel.hidden = panel.dataset.accountSettingsPanel !== selectedTab;
      });
    });
  });
  guestProfileForm.addEventListener('submit', async event => {
    event.preventDefault();
    guestProfileStatus.textContent = '';
    const submit = guestProfileForm.querySelector('[type="submit"]');
    submit.disabled = true;
    try {
      const response = await fetch('api.php?action=update_guest_profile', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': guestCsrf },
        body: JSON.stringify(Object.fromEntries(new FormData(guestProfileForm)))
      });
      const result = await response.json();
      if (!response.ok) throw new Error(result.error || 'Unable to update your account details.');
      if (!result.user) throw new Error('The account service returned an unexpected response.');
      if (typeof result.csrf === 'string') guestCsrf = result.csrf;
      displayGuestProfile(result.user);
      guestProfileForm.elements.current_password.value = '';
      guestProfileStatus.textContent = 'Your account details have been updated.';
    } catch (error) {
      guestProfileStatus.textContent = error instanceof TypeError
        ? 'Could not reach the account service. Please try again.'
        : error.message;
    } finally {
      submit.disabled = false;
    }
  });
  accountSettingsClose.addEventListener('click', closeAccountSettings);
  accountSettings.addEventListener('click', event => {
    if (event.target === accountSettings) closeAccountSettings();
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && accountSettings.classList.contains('open')) closeAccountSettings();
  });
  async function loadBookings() {
    refreshBookings.disabled = true;
    bookingsStatus.textContent = 'Loading your bookings...';
    bookingsList.replaceChildren();
    try {
      const r = await fetch('api.php?action=my_bookings');
      const result = await r.json();
      if (!r.ok) throw new Error(result.error || 'Unable to load your bookings.');
      if (!Array.isArray(result.bookings)) throw new Error('The booking service returned an unexpected response.');
      if (!result.bookings.length) {
        bookingsStatus.textContent = 'No bookings found for this account yet.';
        return;
      }

      const table = document.createElement('table');
      const headings = ['Reference', 'Room', 'Check-in', 'Check-out', 'Guests', 'Total', 'Downpayment', 'Status', 'GCash payment', 'Refund', 'Action'];
      const head = table.createTHead().insertRow();
      headings.forEach(label => {
        const cell = document.createElement('th');
        cell.scope = 'col';
        cell.textContent = label;
        head.append(cell);
      });
      const body = table.createTBody();
      const statuses = new Set(['Pending', 'Confirmed', 'Cancelled', 'Completed']);
      result.bookings.forEach(booking => {
        const row = body.insertRow();
        [booking.ref, booking.room, booking.check_in, booking.check_out, booking.guests,
          P(booking.total), P(booking.deposit)].forEach(value => {
          row.insertCell().textContent = String(value ?? '');
        });
        const statusCell = row.insertCell();
        const badge = document.createElement('span');
        badge.className = `tag ${statuses.has(booking.status) ? booking.status : 'Pending'}`;
        badge.textContent = statuses.has(booking.status) ? booking.status : 'Pending';
        statusCell.append(badge);
        const paymentCell = row.insertCell();
        const paymentStatus = booking.payment_status || 'Unpaid';
        paymentCell.textContent = paymentStatus === 'Paid'
          ? 'Paid'
          : paymentStatus === 'Submitted'
            ? 'Reference submitted; waiting for hotel verification.'
            : 'Unpaid';
        if (paymentStatus === 'Unpaid' && ['Pending', 'Confirmed'].includes(booking.status)) {
          const details = document.createElement('details');
          details.className = 'payment-details';
          const summary = document.createElement('summary');
          summary.textContent = 'Pay via GCash';
          const image = document.createElement('img');
          image.className = 'payment-qr';
          image.src = 'images/gcash-qr.png';
          image.alt = 'Bella Vista GCash payment QR code';
          const instructions = document.createElement('p');
          instructions.textContent = `Scan and pay the downpayment of ${P(booking.deposit)}. Enter your GCash transaction reference below.`;
          const paymentForm = document.createElement('form');
          paymentForm.dataset.paymentForm = String(booking.id);
          const referenceLabel = document.createElement('label');
          referenceLabel.textContent = 'GCash transaction reference';
          const referenceInput = document.createElement('input');
          referenceInput.name = 'reference';
          referenceInput.required = true;
          referenceInput.minLength = 13;
          referenceInput.maxLength = 20;
          referenceInput.pattern = '\\d{13,20}';
          referenceInput.inputMode = 'numeric';
          referenceInput.autocomplete = 'off';
          referenceInput.placeholder = 'Enter reference number';
          referenceLabel.append(referenceInput);
          const paymentButton = document.createElement('button');
          paymentButton.type = 'submit';
          paymentButton.className = 'btn sm';
          paymentButton.textContent = 'Submit payment reference';
          const paymentStatusMessage = document.createElement('p');
          paymentStatusMessage.className = 'err';
          paymentStatusMessage.dataset.paymentStatus = '';
          paymentStatusMessage.setAttribute('role', 'status');
          paymentForm.append(referenceLabel, paymentButton, paymentStatusMessage);
          details.append(summary, image, instructions, paymentForm);
          paymentCell.append(details);
        }
        const refundCell = row.insertCell();
        const refundStatus = booking.refund_status || 'Not Requested';
        refundCell.textContent = refundStatus === 'Requested'
          ? `Requested: ${P(booking.deposit)}`
          : refundStatus === 'Not Eligible'
            ? 'Not eligible (cancelled within 3 days)'
            : refundStatus === 'Refunded'
              ? 'Refunded'
              : 'Not requested';
        const actionCell = row.insertCell();
        if (['Pending', 'Confirmed', 'Completed'].includes(booking.status) && booking.check_in >= today()) {
          const button = document.createElement('button');
          button.type = 'button';
          button.className = 'btn sm bad';
          button.textContent = 'Cancel booking';
          button.dataset.cancelBooking = String(booking.id);
          actionCell.append(button);
        } else if (booking.status === 'Cancelled'
          && ['Paid', 'Submitted'].includes(paymentStatus)
          && refundStatus === 'Not Requested') {
          const button = document.createElement('button');
          button.type = 'button';
          button.className = 'btn sm';
          button.textContent = 'Request refund review';
          button.dataset.requestRefund = String(booking.id);
          actionCell.append(button);
        } else if (booking.status === 'Cancelled' && refundStatus === 'Requested') {
          actionCell.textContent = 'Refund under review';
        } else if (booking.status === 'Cancelled' && refundStatus === 'Refunded') {
          actionCell.textContent = 'Refunded';
        } else if (booking.status === 'Cancelled') {
          actionCell.textContent = 'Already cancelled';
        } else if (booking.status === 'Completed') {
          actionCell.textContent = 'Stay completed';
        } else {
          actionCell.textContent = 'Cancellation unavailable';
        }
      });
      bookingsList.append(table);
      bookingsStatus.textContent = `${result.bookings.length} booking(s) found.`;
    } catch (error) {
      bookingsStatus.textContent = error instanceof TypeError
        ? 'Could not reach the booking service. Please try again.'
        : error.message;
    } finally {
      refreshBookings.disabled = false;
    }
  }

  const showBookings = () => {
    bookingsSection.hidden = false;
    loadBookings();
  };
  myBookingsLink.addEventListener('click', showBookings);
  dashboardBookingsLink.addEventListener('click', showBookings);
  refreshBookings.addEventListener('click', loadBookings);
  bookingsList.addEventListener('click', async event => {
    const refundButton = event.target.closest('[data-request-refund]');
    if (refundButton) {
      if (!window.confirm('Request a refund review for this cancelled, paid booking? The hotel will verify the payment and cancellation policy before sending any refund.')) return;
      refundButton.disabled = true;
      try {
        const response = await fetch('api.php?action=request_refund_review', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': guestCsrf },
          body: JSON.stringify({ id: Number(refundButton.dataset.requestRefund) })
        });
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || 'Unable to request a refund review.');
        await loadBookings();
        bookingsStatus.textContent = 'Refund review requested. The hotel will check the payment and cancellation policy.';
      } catch (error) {
        bookingsStatus.textContent = error instanceof TypeError
          ? 'Could not reach the refund service. Please try again.'
          : error.message;
        refundButton.disabled = false;
      }
      return;
    }
    const button = event.target.closest('[data-cancel-booking]');
    if (!button || !window.confirm('Cancel this booking? If the GCash payment is paid or submitted and check-in is at least 3 days away, the full downpayment will be requested for refund. Cancellations less than 3 days before check-in are non-refundable. Eligible refunds are sent manually by the hotel.')) return;
    button.disabled = true;
    try {
      const response = await fetch('api.php?action=cancel_booking', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': guestCsrf },
        body: JSON.stringify({ id: Number(button.dataset.cancelBooking) })
      });
      const result = await response.json();
      if (!response.ok) throw new Error(result.error || 'Unable to cancel this booking.');
      await loadBookings();
      loadAvailability();
      bookingsStatus.textContent = result.refund_status === 'Requested'
        ? `Booking cancelled. The ${P(result.refund_amount)} refund is requested; the hotel will send it after verifying the GCash transfer.`
        : result.refund_status === 'Not Eligible'
          ? 'Booking cancelled. The payment is not refundable because cancellation is less than 3 days before check-in.'
          : 'Booking cancelled. No refund was requested because no payment is recorded as paid or submitted.';
    } catch (error) {
      bookingsStatus.textContent = error instanceof TypeError
        ? 'Could not reach the booking service. Please try again.'
        : error.message;
      button.disabled = false;
    }
  });
  bookingsList.addEventListener('submit', async event => {
    const form = event.target.closest('form[data-payment-form]');
    if (!form) return;
    event.preventDefault();
    const button = form.querySelector('[type="submit"]');
    const status = form.querySelector('[data-payment-status]');
    button.disabled = true;
    status.textContent = '';
    try {
      const response = await fetch('api.php?action=submit_payment', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': guestCsrf },
        body: JSON.stringify({
          id: Number(form.dataset.paymentForm),
          reference: form.elements.reference.value.trim()
        })
      });
      const result = await response.json();
      if (!response.ok) throw new Error(result.error || 'Unable to submit payment reference.');
      await loadBookings();
      bookingsStatus.textContent = 'Payment reference submitted. The hotel will verify your GCash transfer.';
    } catch (error) {
      status.textContent = error instanceof TypeError
        ? 'Could not reach the payment service. Please try again.'
        : error.message;
      button.disabled = false;
    }
  });
  changePasswordForm.addEventListener('submit', async e => {
    e.preventDefault();
    changePasswordStatus.textContent = '';
    const submit = changePasswordForm.querySelector('[type="submit"]');
    submit.disabled = true;
    try {
      const response = await fetch('api.php?action=change_password', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': guestCsrf },
        body: JSON.stringify(Object.fromEntries(new FormData(changePasswordForm)))
      });
      const result = await response.json();
      if (!response.ok) throw new Error(result.error || 'Unable to change your password.');
      changePasswordForm.reset();
      changePasswordStatus.textContent = 'Your password has been changed.';
    } catch (error) {
      changePasswordStatus.textContent = error instanceof TypeError
        ? 'Could not reach the account service. Please try again.'
        : error.message;
    } finally {
      submit.disabled = false;
    }
  });

  async function loadGuestAccount() {
    try {
      const r = await fetch('api.php?action=account');
      const result = await r.json();
      if (!r.ok) throw new Error(result.error || 'Unable to verify your sign-in status.');
      if (typeof result.csrf !== 'string' || !result.csrf) {
        throw new Error('Could not verify your session. Refresh and sign in again.');
      }
      guestCsrf = result.csrf;
      if (!result.user) {
        let loginOptional = false;
        try {
          const contentResponse = await fetch('api.php?action=site_content');
          if (contentResponse.ok) {
            const content = await contentResponse.json();
            loginOptional = content.booking_login_required === '0';
          }
        } catch (e) {}
        if (loginOptional) {
          bookingAccess.hidden = true;
          f.hidden = false;
          el.name.readOnly = false;
          el.email.readOnly = false;
          bookingAccessStatus.textContent = 'Guest booking without an account is enabled.';
        } else {
          bookingAccessStatus.textContent = 'Sign in or create an account to continue.';
        }
        return;
      }

      accountLink.hidden = true;
      guestDashboard.hidden = false;
      guestDashboardLink.hidden = false;
      myBookingsLink.hidden = false;
      accountSettingsLink.hidden = false;
      guestLogout.hidden = false;
      displayGuestProfile(result.user);
      el.name.readOnly = true;
      el.email.readOnly = true;
      helpForm.elements.name.readOnly = true;
      bookingAccess.hidden = true;
      f.hidden = false;
      if (location.hash === '#guestDashboard') {
        requestAnimationFrame(() => guestDashboard.scrollIntoView({ behavior: 'smooth' }));
      }
    } catch (error) {
      bookingAccessStatus.textContent = error instanceof TypeError
        ? 'Could not reach the account service. Please refresh and try again.'
        : error.message;
    }
  }

  guestLogout.addEventListener('click', async e => {
    e.preventDefault();
    try {
      const r = await fetch('api.php?action=logout', {
        method: 'POST',
        headers: { 'X-CSRF-Token': guestCsrf }
      });
      const result = await r.json();
      if (!r.ok) {
        window.alert(result.error || 'Unable to sign out.');
        return;
      }
      location.reload();
    } catch (e) {
      window.alert('Could not reach the account service. Check the server and database.');
    }
  });
  loadGuestAccount();
