(() => {
  'use strict';
  const {mount, categoryPicker, refresh, announce} = BCDiscoveryControls;
  BCDiscovery.catalog().then(content => {
    const brand = content.brands[document.body.dataset.brandId];
    if (brand) mount(document.querySelector('.profile-heading'), 'brand', brand.id, brand.label);
    function cards() {
      document.querySelectorAll('.related-look-card').forEach(card => {
        const id = card.querySelector('[data-look-id]')?.dataset.lookId, look = content.looks[id];
        if (look) mount(card, 'look', id, look.label);
      });
      document.querySelectorAll('#wwTrack .ww-slide').forEach(card => {
        const look = content.looks[card.id];
        if (look) mount(card.querySelector('figcaption') || card, 'look', look.id, look.label);
      });
    }
    cards(); document.addEventListener('workwear:updated', cards);
    const track = document.querySelector('#wwTrack');
    if (track) {
      const observer = new MutationObserver(cards); observer.observe(track, {childList:true});
      const categories = Object.fromEntries(['workdays','client-meetings','networking','leadership-speaking'].map(id => [id, content.categories[id]]));
      categoryPicker(document.querySelector('#outfit-ideas'), categories);
    }
    const shop = document.getElementById('dialog-shop');
    if (shop) {
      function detail() {
        const look = content.looks[shop.dataset.lookId], parent = shop.parentElement;
        const existing = parent.querySelector('[data-bc-kind="look"]');
        if (existing?.dataset.bcId !== look?.id) existing?.remove();
        if (look) mount(parent, 'look', look.id, look.label);
        refresh();
      }
      new MutationObserver(detail).observe(shop, {attributes:true, attributeFilter:['data-look-id','hidden']}); detail();
    }
  }).catch(() => announce('Save controls could not load the current look content. Please reload to try again.'));
  const footer = document.querySelector('.footer-links') || document.querySelector('footer');
  if (footer && !footer.querySelector('[href="/discovery-privacy/"]')) {
    const link = document.createElement('a'); link.href = '/discovery-privacy/'; link.textContent = 'Saved looks & email privacy'; footer.append(link);
  }
})();
