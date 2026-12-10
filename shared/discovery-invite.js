(() => {
  'use strict';
  const sheet = document.createElement('dialog');
  sheet.className = 'bc-email-sheet';
  sheet.setAttribute('aria-labelledby', 'bc-email-title');
  sheet.setAttribute('aria-describedby', 'bc-email-description');
  sheet.innerHTML = `
    <style>
    .bc-email-sheet{box-sizing:border-box;position:fixed;inset:auto 0 0;margin:0 auto;width:min(100%,540px);max-height:90dvh;overflow:auto;border:1px solid #ddd8d0;border-radius:16px 16px 0 0;padding:28px;background:#faf9f6;color:#1a1a2e;font:16px/1.55 'DM Sans',Arial,sans-serif}
    .bc-email-sheet::backdrop{background:rgba(26,26,46,.45)}.bc-email-sheet h2{font:30px/1.2 'Playfair Display',Georgia,serif;margin:12px 0}
    .bc-email-sheet button,.bc-email-sheet input{box-sizing:border-box;min-height:44px;font:inherit;border:1px solid #9a7847;border-radius:4px;padding:10px 14px}.bc-email-sheet input{display:block;width:100%;margin:8px 0 12px;background:white;color:#1a1a2e}
    .bc-email-sheet button{cursor:pointer;background:transparent;color:#1a1a2e}.bc-email-sheet button[type=submit]{width:100%;background:#1a1a2e;color:#faf9f6}.bc-email-sheet button:disabled{cursor:wait;opacity:.7}
    .bc-email-sheet .bc-email-close{float:right}.bc-email-sheet small{display:block;margin:16px 0;font-size:13px}.bc-email-sheet a{color:inherit}.bc-email-sheet :focus-visible{outline:3px solid #9a7847;outline-offset:3px}
    </style>
    <button type="button" class="bc-email-close" aria-label="Close email invitation">Close</button>
    <h2 id="bc-email-title" tabindex="-1"></h2>
    <p id="bc-email-description"></p>
    <form>
      <label for="bc-email-address">Email address</label>
      <input id="bc-email-address" name="email" type="email" autocomplete="email" maxlength="254" required>
      <button type="submit">Email me looks</button>
      <small>By selecting “Email me looks,” you agree to receive Brand Codex emails based on your selections. Unsubscribe anytime. <a href="https://brandcodex100.com/discovery-privacy/">Privacy and site information</a></small>
    </form>
    <p class="bc-email-error" role="alert"></p>
    <p class="bc-email-status" role="status"></p>
    <p class="bc-email-local">Your selections stay saved in this browser whether or not you sign up.</p>
    <button type="button" class="bc-email-dismiss">Keep browsing</button>`;
  document.body.append(sheet);
  const title = sheet.querySelector('h2'), description = sheet.querySelector('#bc-email-description');
  const form = sheet.querySelector('form'), email = sheet.querySelector('input');
  const submit = sheet.querySelector('[type=submit]'), error = sheet.querySelector('[role=alert]');
  const status = sheet.querySelector('[role=status]'), dismiss = sheet.querySelector('.bc-email-dismiss');
  let send, opener, busy = false;
  sheet.querySelector('.bc-email-close').addEventListener('click', () => sheet.close());
  dismiss.addEventListener('click', () => sheet.close());
  sheet.addEventListener('close', () => {
    form.reset();
    if (opener?.isConnected) opener.focus();
  });
  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (busy || !form.reportValidity()) return;
    busy = true; submit.disabled = true; error.textContent = '';
    status.textContent = 'Submitting your email…';
    try {
      const result = await send(email.value.trim());
      if (!['queued', 'subscribed', 'waiting', 'existing'].includes(result?.status)) throw new Error();
      form.hidden = true; description.textContent = ''; title.textContent = 'You’re on the list.';
      status.textContent = result.status === 'waiting'
        ? 'We’ll email when matching looks are published.'
        : 'We’ll email looks that match your choices.';
      if (result.status === 'existing') {
        title.textContent = 'Check your email preferences.';
        status.textContent = 'If this address has an active discovery subscription, a preferences link is on its way. Your saved collection remains in this browser.';
      }
      dismiss.textContent = 'Continue browsing';
      if (sheet.open) title.focus();
    } catch {
      status.textContent = '';
      error.textContent = 'We couldn’t complete signup. Please try again. Your selections are still saved in this browser.';
      if (sheet.open) email.focus();
    } finally {
      busy = false; submit.disabled = false;
    }
  });
  function open(context, submitEmail) {
    if (sheet.open || busy) return;
    if (!['look', 'brand', 'category'].includes(context?.kind) ||
        typeof context.label !== 'string' || !context.label.trim() ||
        typeof submitEmail !== 'function') throw new Error('Email invitation is unavailable.');
    const label = context.label.trim(), occasion = context.occasion?.trim() || 'this occasion';
    title.textContent = context.kind === 'look' ? 'More looks like this?' :
      context.kind === 'brand' ? 'Looks featuring ' + label + '?' : 'New looks for ' + label + '?';
    description.textContent = context.kind === 'look' ? 'Get more looks for ' + occasion + '.' :
      context.kind === 'brand' ? 'Receive looks featuring ' + label + ' and, when available, similar brands.' :
      'Receive new looks for ' + label + '.';
    send = submitEmail; opener = document.activeElement;
    form.hidden = false; form.reset(); error.textContent = ''; status.textContent = '';
    dismiss.textContent = 'Keep browsing'; sheet.showModal(); email.focus();
  }
  window.BCDiscoveryInvite = Object.freeze({ open });
})();
