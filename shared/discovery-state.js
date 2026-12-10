(() => {
  'use strict';

  const key = 'bc.discovery.v1';
  const groups = { look: 'looks', brand: 'brands', category: 'categories' };
  const empty = () => ({
    version: 1,
    looks: [],
    brands: [],
    categories: [],
    invitationSeen: false
  });

  function validRecord(record) {
    return record !== null &&
      typeof record === 'object' &&
      typeof record.id === 'string' &&
      /^[a-zA-Z0-9][a-zA-Z0-9._-]{0,127}$/.test(record.id) &&
      typeof record.label === 'string' &&
      record.label.trim().length > 0;
  }

  function read() {
    try {
      const raw = localStorage.getItem(key);
      if (raw === null) return empty();
      const state = JSON.parse(raw);
      const valid = state?.version === 1 &&
        typeof state.invitationSeen === 'boolean' &&
        Object.values(groups).every(group =>
          Array.isArray(state[group]) &&
          state[group].every(validRecord)
        );
      if (!valid) throw new Error('Invalid saved selections');
      return state;
    } catch {
      throw new Error('This browser’s saved selections could not be read.');
    }
  }

  function write(state) {
    try {
      localStorage.setItem(key, JSON.stringify(state));
    } catch {
      throw new Error('This browser could not save your selection. Please try again.');
    }
    window.dispatchEvent(new Event('bc:discovery-change'));
  }

  function has(kind, id) {
    const group = groups[kind];
    if (!group) throw new Error('Unknown selection type');
    return read()[group].some(record => record.id === id);
  }

  function toggle(kind, record, subscribed = false) {
    const group = groups[kind];
    if (!group || !validRecord(record)) {
      throw new Error('This selection could not be saved.');
    }
    const state = read();
    const index = state[group].findIndex(item => item.id === record.id);
    const saved = index < 0;
    const invite = saved && !subscribed && !state.invitationSeen;
    if (saved) {
      const snapshot = JSON.parse(JSON.stringify(record));
      state[group].push({ ...snapshot, savedAt: new Date().toISOString() });
    } else {
      state[group].splice(index, 1);
    }
    if (invite) state.invitationSeen = true;
    write(state);
    return { saved, invite };
  }

  window.addEventListener('storage', event => {
    if (event.key === key || event.key === null) {
      window.dispatchEvent(new Event('bc:discovery-change'));
    }
  });

  window.BCDiscoveryStore = Object.freeze({ read, has, toggle });
})();
