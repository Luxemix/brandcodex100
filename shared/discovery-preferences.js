(async () => {
  'use strict';
  const api = BCDiscovery, status = document.getElementById('preferences-status');
  const form = document.getElementById('preferences-form'), choices = document.getElementById('preferences-choices');
  const stop = document.getElementById('stop-discovery');
  document.getElementById('recovery-form').addEventListener('submit', async event => {
    event.preventDefault(); const button = event.target.querySelector('button'); button.disabled = true;
    try {
      await api.request('recover', {email:document.getElementById('recovery-email').value.trim()}, false);
      status.textContent = 'If this address has an active discovery subscription, a preferences link is on its way.';
    } catch { status.textContent = 'We could not request a link. Please try again later.'; }
    finally { button.disabled = false; }
  });
  function stopped() { status.textContent = 'Brand Codex discovery emails are stopped. An email already being sent may still arrive.'; form.hidden = true; stop.hidden = true; }
  try {
    const token = new URLSearchParams(location.hash.slice(1)).get('token');
    if (token) history.replaceState(null, '', location.pathname);
    let account;
    if (token) {
      try { account = await api.exchange(token); }
      catch { account = await api.request('status'); }
    } else account = await api.request('status');
    if (account.status !== 'active') { stopped(); return; }
    const content = await api.catalog();
    const labels = {looks:'Saved looks',brands:'Favorite brands',categories:'Followed categories'};
    for (const kind of Object.keys(labels)) {
      const fieldset = document.createElement('fieldset'), legend = document.createElement('legend');
      legend.textContent = labels[kind]; fieldset.append(legend);
      const ids = account.preferences[kind];
      if (!ids.length) { const empty = document.createElement('p'); empty.textContent = 'No choices in this group.'; fieldset.append(empty); }
      for (const id of ids) {
        const label = document.createElement('label'), input = document.createElement('input');
        input.type = 'checkbox'; input.checked = true; input.name = kind; input.value = id;
        label.append(input, document.createTextNode(content[kind][id]?.label || id)); fieldset.append(label);
      }
      choices.append(fieldset);
    }
    form.hidden = false; stop.hidden = false; status.textContent = 'Your current email choices are shown below.';
    form.addEventListener('submit', async event => {
      event.preventDefault(); const submit = form.querySelector('button'); submit.disabled = true;
      try {
        const preferences = Object.fromEntries(Object.keys(labels).map(kind => [kind, [...form.querySelectorAll('input:checked')].filter(input => input.name === kind).map(input => input.value)]));
        const result = await api.request('sync', {preferences, revision:Date.now()});
        if (result.status !== 'active') throw new Error(); status.textContent = 'Email preferences saved.';
      } catch { status.textContent = 'Preferences could not be saved. Please try again.'; }
      finally { submit.disabled = false; }
    });
    stop.addEventListener('click', async () => {
      stop.disabled = true;
      try { await api.stop(); stopped(); } catch { status.textContent = 'We could not stop emails. Please try again or use the unsubscribe link in your email.'; }
      finally { stop.disabled = false; }
    });
  } catch { status.textContent = 'Open a current email-preferences link to continue.'; document.getElementById('preferences-help').hidden = false; }
})();
