(() => {
  const form = document.querySelector('#authForm');
  const status = document.querySelector('#authStatus');
  const action = form.dataset.action;
  let csrf = '';

  async function readJson(response) {
    const contentType = response.headers.get('content-type') || '';
    if (!contentType.toLowerCase().includes('application/json')) {
      throw new Error('The account service did not return JSON. Open this page through a PHP-enabled server.');
    }

    const text = await response.text();
    try {
      return JSON.parse(text);
    } catch (error) {
      if (error instanceof SyntaxError) throw new Error('The account service returned invalid JSON.');
      throw error;
    }
  }

  async function loadSession() {
    try {
      const response = await fetch('api.php?action=account');
      const result = await readJson(response);
      if (!response.ok) throw new Error(result.error || 'Unable to open the account service.');
      if (result.user) {
        location.replace('index.html#guestDashboard');
        return;
      }
      csrf = result.csrf;
      form.hidden = false;
    } catch (error) {
      status.textContent = error instanceof TypeError
        ? 'Could not reach the account service. Check the server and database.'
        : error.message;
      form.hidden = false;
    }
  }

  form.addEventListener('submit', async event => {
    event.preventDefault();
    status.textContent = '';
    const body = Object.fromEntries(new FormData(form));
    if (action === 'signup' && form.elements.accepted_terms && !form.elements.accepted_terms.checked) {
      status.textContent = 'Accept the terms and conditions to create an account.';
      return;
    }
    if (action === 'signup' && body.password !== body.confirm_password) {
      status.textContent = 'Passwords do not match.';
      return;
    }

    const submit = form.querySelector('[type="submit"]');
    submit.disabled = true;
    try {
      const response = await fetch(`api.php?action=${action}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify(body)
      });
      const result = await readJson(response);
      if (!response.ok) throw new Error(result.error || 'Unable to create your account.');
      location.replace('index.html#guestDashboard');
    } catch (error) {
      status.textContent = error instanceof TypeError
        ? 'Could not reach the account service. Check the server and database.'
        : error.message;
      submit.disabled = false;
    }
  });

  loadSession();
})();
