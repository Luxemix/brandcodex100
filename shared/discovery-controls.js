(() => {
  'use strict';
  const store = BCDiscoveryStore, api = BCDiscovery;
  const groups = {look:'looks', brand:'brands', category:'categories'};
  const names = {look:['Save look','Saved look'],brand:['Favorite brand','Favorite brand saved'],category:['Follow category','Following category']};
  const style = document.createElement('link'); style.rel = 'stylesheet'; style.href = '/shared/discovery-style.css?v=20261210b'; document.head.append(style);
  const toast = document.createElement('p'); toast.className = 'bc-choice-status bc-choice-toast'; toast.setAttribute('role','status'); document.body.append(toast);
  let timer;
  function announce(message) { toast.textContent = message; clearTimeout(timer); timer = setTimeout(() => { toast.textContent = ''; }, 7000); }
  function refresh() {
    document.querySelectorAll('[data-bc-kind][data-bc-id]').forEach(button => {
      try {
        const selected = store.has(button.dataset.bcKind, button.dataset.bcId);
        button.setAttribute('aria-pressed', String(selected));
        button.textContent = names[button.dataset.bcKind][selected ? 1 : 0];
        button.setAttribute('aria-label', button.textContent + ': ' + button.dataset.bcLabel);
      } catch { button.setAttribute('aria-pressed','false'); }
    });
  }
  async function save(kind, id, ensure = false) {
    const content = await api.catalog(), record = content[groups[kind]]?.[id];
    if (!record) throw new Error('This item is unavailable. Please reload to try again.');
    if (ensure && store.has(kind, id)) { announce(record.label + ' is already in My Looks.'); return; }
    const result = store.toggle(kind, record, api.recognized());
    announce(record.label + (result.saved ? ' saved in My Looks.' : ' removed from My Looks.'));
    if (result.invite) api.invite({kind, ...record});
  }
  function mount(parent, kind, id, label) {
    if (!parent || parent.querySelector('[data-bc-kind="' + kind + '"]')) return;
    const button = document.createElement('button'); button.type = 'button'; button.className = 'bc-choice';
    Object.assign(button.dataset, {bcKind:kind, bcId:id, bcLabel:label});
    button.addEventListener('click', async event => {
      event.preventDefault(); event.stopPropagation();
      if (button.getAttribute('aria-busy') === 'true') return;
      button.setAttribute('aria-busy','true');
      try { await save(kind, button.dataset.bcId); } catch (error) { announce(error.message); }
      finally { button.removeAttribute('aria-busy'); refresh(); }
    });
    parent.append(button); refresh(); return button;
  }
  function categoryPicker(parent, categories) {
    if (!parent || parent.querySelector('.bc-follows')) return;
    const group = document.createElement('div'); group.className = 'bc-follows';
    const label = document.createElement('label'); label.textContent = 'Follow an occasion ';
    const select = document.createElement('select'); select.setAttribute('aria-label','Choose an occasion to follow');
    select.add(new Option('Choose an occasion', ''));
    Object.values(categories).forEach(item => select.add(new Option(item.label, item.id)));
    label.append(select); group.append(label); parent.append(group);
    select.addEventListener('change', () => {
      group.querySelector('button')?.remove(); const item = categories[select.value];
      if (item) mount(group, 'category', item.id, item.label);
    });
  }
  window.BCDiscoveryControls = {mount, categoryPicker, refresh, announce};
  const navigation = document.querySelector('header nav');
  if (navigation && !navigation.querySelector('a[href="/my-looks/"]')) {
    const link = document.createElement('a'); link.href = '/my-looks/'; link.textContent = 'My Looks'; navigation.append(link);
  }
  if (location.pathname === '/my-looks/' || location.pathname === '/my-looks/index.html') {
    const panel = document.createElement('section'); panel.className = 'bc-email-controls';
    panel.innerHTML = '<button type="button" class="bc-choice">Email me looks from my choices</button> <a href="/email-preferences/">Email preferences</a><p class="bc-choice-status" role="status"></p>';
    document.querySelector('.local-note').after(panel);
    panel.querySelector('button').hidden = api.recognized();
    panel.querySelector('button').addEventListener('click', () => {
      const state = store.read();
      for (const [kind, group] of Object.entries(groups)) if (state[group].length) { api.invite({kind, ...state[group].at(-1)}); return; }
      announce('Save a look, favorite a brand, or follow a category first.');
    });
    window.addEventListener('bc:email-change', () => { panel.querySelector('button').hidden = api.recognized(); });
    window.addEventListener('bc:email-sync', event => { panel.querySelector('p').textContent = event.detail.ok ? '' : 'Saved here. Email choices have not synced yet; we’ll retry when you reconnect or reload.'; });
    const handoff = new URLSearchParams(location.hash.slice(1)), kind = handoff.get('save'), id = handoff.get('id');
    if (groups[kind] && id) {
      save(kind, id, true).then(() => history.replaceState(null, '', location.pathname)).catch(error => announce(error.message));
    }
  }
  window.addEventListener('bc:discovery-change', refresh);
  const surfaces = document.createElement('script'); surfaces.src = '/shared/discovery-surfaces.js?v=20261210'; document.head.append(surfaces);
})();
