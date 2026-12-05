/* Both the saved fallback and live gallery use this selector and renderer. */
(() => {
  'use strict';
  const excluded = new Set(['draft', 'private', 'hold', 'unreviewed', 'revise', 'archived']);
  const escape = value => String(value || '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const base = 'https://www.luxemix.com/lookbook/';
  function select(data, navigation) {
    if (!Array.isArray(data?.looks) || typeof navigation?.isWorkwear !== 'function') throw Error('Published Lookbook feed unavailable');
    return data.looks.filter(look => !excluded.has(look.publicationStatus) && navigation.isWorkwear(look))
      .sort((a, b) => String(b.publishedOn || '').localeCompare(String(a.publishedOn || '')));
  }
  function render(looks, navigation) {
    return looks.map((look, index) => {
      const image = new URL(look.image, base);
      if (image.origin !== 'https://www.luxemix.com') throw Error('Unexpected outfit image origin');
      const from = encodeURIComponent('/looks?collection=workwear-edit');
      const href = base + '?from=brand-codex-workwear#/look/' + encodeURIComponent(look.id) + '?from=' + from;
      const occasions = (look.occasion || []).map(value => {
        const category = navigation.normalizeOccasion(value)[0] || navigation.categoriesFor(look)[0];
        return `<a href="${base}?from=brand-codex-workwear#/looks?occasion=${encodeURIComponent(category)}">${escape(value)}</a>`;
      }).join(' · ');
      return `<figure class="ww-slide" id="${escape(look.id)}"><button class="look-open" type="button" data-index="${index}" aria-label="Enlarge: ${escape(look.title)}"><img src="${escape(image.href)}" alt="${escape(look.alt)}" width="941" height="1672" loading="lazy" decoding="async"></button><figcaption><h3>${escape(look.title)}</h3><p class="wear-it-for">Wear it for ${occasions}</p><a class="gallery-shop" href="${escape(href)}">View look on LuxeMix</a></figcaption></figure>`;
    }).join('');
  }
  window.WorkwearPublished = {select, render};
})();
