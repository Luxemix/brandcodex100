(() => {
  'use strict';
  const brand = window.CODEX_CATALOG?.brands?.find(
    item => item.id === document.body.dataset.brandId
  );
  if (!brand) return;
  const track = (name, values = {}) => window.bcTrack?.(name, {
    brand: brand.name,
    aesthetic: (brand.worlds || []).join(' | '),
    price_tier: brand.priceVerified ? brand.priceTier.length : 'under_review',
    page: 'brand_profile',
    ...values
  });
  const params = new URLSearchParams(location.search);
  function directoryUrl(value) {
    if (!value) return null;
    try {
      const url = new URL(value, location.origin);
      return url.origin === location.origin && url.pathname === '/' &&
        !url.username && !url.password ? url : null;
    } catch { return null; }
  }
  let saved = null;
  try {
    // Retain the existing storage key so saved searches keep working.
    saved = JSON.parse(sessionStorage.getItem('bc_aritzia_return') || 'null');
  } catch {}
  const backTo = directoryUrl(params.get('from')) ||
    (saved?.brand === brand.id ? directoryUrl(saved.url) : null);
  const back = document.getElementById('profile-back');
  if (back && backTo) {
    back.href = backTo.href;
    back.textContent = '← Back to your results';
  }
  const section = document.getElementById('related-looks');
  const lookId = params.get('look');
  const candidate = lookId && document.getElementById('related-' + lookId);
  const card = candidate && section?.contains(candidate) ? candidate : null;
  if (card && location.hash === '#related-looks') {
    card.scrollIntoView({block: 'start'});
  }
  track('brand_open');
  document.getElementById('visit-brand')?.addEventListener('click', event => {
    track('shop_click', {link_url: event.currentTarget.href, link_type: 'button'});
  });
  document.querySelectorAll('.lookbook-outfit-link').forEach(link => {
    let target;
    try { target = new URL(link.href); } catch { return; }
    if (target.protocol !== 'https:' ||
        !/^(www\.)?luxemix\.com$/.test(target.hostname) ||
        !/^\/lookbook(?:\/|$)/.test(target.pathname)) return;
    target.searchParams.set('from', 'brand-codex-' + brand.id);
    link.href = target.href;
    link.addEventListener('click', () => {
      const collection = new URLSearchParams(target.hash.split('?')[1] || '');
      const id = link.dataset.lookId || collection.get('collection');
      const name = link.dataset.lookName ||
        document.getElementById('related-title')?.textContent.trim() || '';
      track('cross_site_click', {
        link_url: link.href,
        link_type: link.dataset.linkType || 'lookbook_context',
        ...(id ? {look_id: id, look_name: name} : {})
      });
    });
  });
  try {
    const source = new URL(document.referrer);
    if (source.protocol === 'https:' &&
        /^(www\.)?luxemix\.com$/.test(source.hostname)) {
      track('cross_site_arrival', {
        link_type: 'from_luxemix',
        ...(card ? {
          look_id: lookId,
          look_name: card.querySelector('h3')?.textContent.trim() || ''
        } : {})
      });
    }
  } catch {}
})();
