(() => {
  'use strict';
  if (window.BCDiscoveryBoot) return;
  window.BCDiscoveryBoot = true;
  const root = 'https://brandcodex100.com/shared/';
  async function load(file, globalName) {
    if (globalName && window[globalName]) return;
    await new Promise((resolve, reject) => {
      const script = document.createElement('script'); script.src = root + file + '?v=20261210c';
      script.onload = resolve; script.onerror = reject; document.head.append(script);
    });
  }
  async function start() {
    await load('discovery-state.js', 'BCDiscoveryStore');
    await load('discovery-client.js', 'BCDiscovery');
    const catalog = await BCDiscovery.catalog();
    if (!catalog.email_enabled && !new URLSearchParams(location.search).has('discovery_preview')) return;
    await load('discovery-invite.js', 'BCDiscoveryInvite');
    await load('discovery-controls.js');
  }
  start().catch(() => {
    const notice = document.createElement('p'); notice.setAttribute('role','status');
    notice.textContent = 'Saved-item controls could not load. Please reload to try again.';
    document.querySelector('main')?.prepend(notice);
  });
})();
