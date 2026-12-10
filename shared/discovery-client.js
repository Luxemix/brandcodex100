(() => {
  'use strict';
  const key = 'bc.email.v1', endpoint = 'https://www.luxemix.com/brandcodex-discovery/';
  const groups = ['looks', 'brands', 'categories'];
  const read = () => JSON.parse(localStorage.getItem(key) || '{}');
  const write = state => localStorage.setItem(key, JSON.stringify(state));
  const choices = () => Object.fromEntries(groups.map(kind => [kind, BCDiscoveryStore.read()[kind].map(item => item.id)]));
  const random = () => [...crypto.getRandomValues(new Uint8Array(32))].map(byte => byte.toString(16).padStart(2, '0')).join('');
  function token() {
    const state = read();
    if (!/^[a-f0-9]{64}$/.test(state.device || '')) { state.device = random(); write(state); }
    return state.device;
  }
  async function request(action, body = {}, authenticated = true, device = null) {
    const headers = {'Content-Type': 'application/json'};
    if (authenticated) headers.Authorization = 'Bearer ' + (device || token());
    const response = await fetch(endpoint, {method:'POST', headers, credentials:'omit', referrerPolicy:'no-referrer',
      body:JSON.stringify({action, ...body}), signal:AbortSignal.timeout(35000)});
    const result = await response.json();
    if (!response.ok) throw new Error(result.error || 'Please try again.');
    return result;
  }
  let contentPromise, lastChoices;
  const catalog = () => contentPromise ||= request('catalog', {}, false).catch(error => { contentPromise = null; throw error; });
  const recognized = () => { try { return Boolean(read().optedIn); } catch { return false; } };
  async function subscribe(email) {
    const result = await request('subscribe', {email, consent:true, preferences:choices()});
    if (!['queued','waiting','subscribed','existing'].includes(result.status)) throw new Error('Signup did not finish.');
    const state = read(); state.optedIn = true; state.authenticated = result.recognized; write(state);
    lastChoices = choices(); window.dispatchEvent(new Event('bc:email-change')); return result;
  }
  let flushing = false;
  async function flush() {
    if (flushing) return; flushing = true;
    try {
      let state = read();
      while (state.authenticated && state.pending?.length) {
        const next = state.pending[0];
        await request('sync', {change:next.change, revision:next.revision});
        state = read(); state.pending = (state.pending || []).filter(item => item.revision !== next.revision); write(state);
      }
      window.dispatchEvent(new CustomEvent('bc:email-sync', {detail:{ok:true}}));
    } catch { window.dispatchEvent(new CustomEvent('bc:email-sync', {detail:{ok:false}})); }
    finally { flushing = false; }
  }
  function changed() {
    try {
      const next = choices(), state = read();
      if (state.authenticated && lastChoices) {
        for (const kind of groups) for (const id of new Set([...lastChoices[kind], ...next[kind]])) {
          const selected = next[kind].includes(id);
          if (selected === lastChoices[kind].includes(id)) continue;
          state.revision = Math.max(Date.now(), (state.revision || 0) + 1);
          (state.pending ||= []).push({revision:state.revision, change:{kind, id, selected}});
        }
        write(state);
      }
      lastChoices = next; flush();
    } catch { window.dispatchEvent(new CustomEvent('bc:email-sync', {detail:{ok:false}})); }
  }
  function invite(context) { BCDiscoveryInvite.open(context, subscribe); }
  async function exchange(linkToken) {
    const device = random(), result = await request('exchange', {token:linkToken}, true, device);
    const state = read(); Object.assign(state, {device, optedIn:true, authenticated:true, pending:[], revision:Date.now()});
    write(state); window.dispatchEvent(new Event('bc:email-change')); return result;
  }
  async function stop() {
    const result = await request('stop'); const state = read();
    state.authenticated = false; state.pending = []; write(state); return result;
  }
  window.BCDiscovery = Object.freeze({catalog, request, recognized, subscribe, invite, exchange, stop, flush});
  try { lastChoices = choices(); flush(); } catch { /* Saving controls report storage failures. */ }
  window.addEventListener('bc:discovery-change', changed);
  window.addEventListener('online', flush);
})();
