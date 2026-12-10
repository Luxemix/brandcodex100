(() => {
  'use strict';
  const data = window.LookbookData, browse = window.LookbookNavigation;
  if (!data || !browse) return;
  const looks = new Map(data.looks.map(look => [look.id, look]));
  const destination = (kind, id) => 'https://brandcodex100.com/my-looks/#save=' + kind + '&id=' + encodeURIComponent(id);
  function link(kind, id, label) {
    const anchor = document.createElement('a'); anchor.className = 'bc-save-link';
    anchor.href = destination(kind, id); anchor.target = '_blank'; anchor.rel = 'noopener noreferrer';
    anchor.textContent = kind === 'look' ? 'Save look ↗' : 'Follow ' + label + ' ↗';
    anchor.setAttribute('aria-label', (kind === 'look' ? 'Save ' : 'Follow ') + label + ' in My Looks on Brand Codex (opens a new tab)');
    return anchor;
  }
  const style = document.createElement('style');
  style.textContent = '.bc-save-link{display:inline-flex;align-items:center;min-height:44px;padding:9px 14px;margin:8px 6px 8px 0;border:1px solid #9a7847;border-radius:4px;background:#faf9f6;color:#1a1a2e;font:500 14px/1.4 Arial,sans-serif;text-decoration:none}.bc-save-link:focus-visible{outline:3px solid #9a7847;outline-offset:3px}.bc-follow-picker{margin:20px 0}.bc-follow-picker label{font-size:14px}.bc-follow-picker select{font:inherit;min-height:44px;max-width:100%;margin:6px;padding:8px}.bc-save-note{font-size:13px}';
  document.head.append(style);
  function enhance() {
    const main = document.querySelector('main'); if (!main) return;
    main.querySelectorAll('.look-card,.feed-card').forEach(card => {
      if (card.querySelector('.bc-save-link')) return;
      const href = card.querySelector('a[href*="/look/"]')?.getAttribute('href') || '';
      const id = decodeURIComponent(href.match(/#\/look\/([^?]+)/)?.[1] || '');
      if (looks.has(id)) card.append(link('look', id, looks.get(id).title));
    });
    const route = location.hash.slice(1), path = route.split('?')[0];
    if (path.startsWith('/look/')) {
      const id = decodeURIComponent(path.slice(6)), look = looks.get(id);
      const actions = main.querySelector('.outfit-actions');
      if (look && actions && !actions.querySelector('.bc-save-link')) actions.append(link('look', id, look.title));
    } else if (!main.querySelector('.bc-follow-picker')) {
      const group = document.createElement('div'); group.className = 'bc-follow-picker';
      const label = document.createElement('label'); label.textContent = 'Follow an occasion ';
      const select = document.createElement('select'); select.setAttribute('aria-label','Choose an occasion to follow');
      select.add(new Option('Choose an occasion', ''));
      Object.entries(browse.categories).forEach(([id, name]) => select.add(new Option(name, id)));
      const params = new URLSearchParams(route.split('?')[1] || '');
      const selected = browse.normalizeOccasion(params.get('occasion') || '');
      if (selected.length === 1) select.value = selected[0];
      label.append(select); group.append(label);
      const note = document.createElement('p'); note.className = 'bc-save-note';
      note.textContent = 'Saves and follows open My Looks on Brand Codex in a new tab.'; group.append(note);
      function update() {
        group.querySelector('.bc-save-link')?.remove();
        if (select.value) label.after(link('category', select.value, browse.categoryLabel(select.value)));
      }
      select.addEventListener('change', update); update(); main.prepend(group);
    }
  }
  let scheduled = false;
  const observer = new MutationObserver(() => {
    if (scheduled) return; scheduled = true;
    requestAnimationFrame(() => { scheduled = false; enhance(); });
  });
  const main = document.querySelector('main'); if (main) observer.observe(main, {childList:true, subtree:true});
  window.addEventListener('hashchange', enhance); enhance();
  const nav = document.querySelector('header nav');
  if (nav && !nav.querySelector('[href="https://brandcodex100.com/my-looks/"]')) {
    const saved = document.createElement('a'); saved.href = 'https://brandcodex100.com/my-looks/';
    saved.textContent = 'My Looks ↗'; saved.target = '_blank'; saved.rel = 'noopener noreferrer'; nav.append(saved);
  }
})();
