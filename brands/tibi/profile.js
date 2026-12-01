(() => {
  'use strict';
  const track = (name, values = {}) => window.bcTrack?.(name, {brand: 'Tibi', price_tier: 3, page: 'brand_profile', ...values});
  const params = new URLSearchParams(location.search);
  let from = params.get('from');
  if (!from) {
    try {
      const saved = JSON.parse(sessionStorage.getItem('bc_aritzia_return') || 'null');
      if (saved?.brand === 'tibi') from = saved.url;
    } catch {}
  }
  if (from) {
    try {
      const destination = new URL(from, location.origin);
      if (destination.origin === location.origin && destination.pathname === '/') {
        const back = document.getElementById('profile-back');
        back.href = destination.href;
        back.textContent = '← Back to your results';
      }
    } catch {}
  }
  const look = params.get('look');
  if (look && location.hash === '#related-looks') {
    document.getElementById('related-' + look)?.scrollIntoView({block: 'start'});
  }
  track('brand_open');
  document.getElementById('visit-brand').addEventListener('click', event => {
    track('shop_click', {link_url: event.currentTarget.href, link_type: 'button'});
  });
  document.querySelectorAll('.lookbook-outfit-link').forEach(link => link.addEventListener('click', () => {
    track('cross_site_click', {link_url: link.href, link_type: 'lookbook_context', look_id: link.dataset.lookId || 'tibi-three-directions', look_name: link.dataset.lookName || 'Tibi, Three Directions'});
  }));
  try {
    if (/^(www\.)?luxemix\.com$/.test(new URL(document.referrer).hostname)) {
      const card = look && document.getElementById('related-' + look);
      track('cross_site_arrival', {link_type: 'from_luxemix', ...(card ? {look_id: look, look_name: card.querySelector('h3').textContent} : {})});
    }
  } catch {}
})();
