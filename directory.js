'use strict';
const catalog = window.CODEX_CATALOG;
const logic = window.CODEX_LOGIC;
const esc = logic.escape;
const $ = selector => document.querySelector(selector);
const params = new URLSearchParams(location.search);
let filters = logic.readFilters(params, catalog);
try {
  const saved = JSON.parse(sessionStorage.getItem('bc_aritzia_return') || 'null');
  if (saved?.url === location.pathname + location.search + location.hash) {
    filters.q = saved.query || '';
    sessionStorage.removeItem('bc_aritzia_return');
  }
} catch {}
let view = ['grid', 'compact', 'list'].includes(params.get('view')) ? params.get('view') : 'grid';
let sort = ['name', 'price-up', 'price-down'].includes(params.get('sort')) ? params.get('sort') : 'name';
let searchTimer;
let cardObserver;
const viewedBrands = new Set();
const track = (name, values) => window.bcTrack?.(name, values);
const brandEvent = brand => ({brand: brand.name, aesthetic: brand.worlds.join(' | '), price_tier: brand.priceVerified ? brand.priceTier.length : 'under_review'});
const controls = {q:'search', world:'aesthetic-filter', when:'occasion-filter', product:'product-filter', price:'price-filter', silhouette:'silhouette-filter', structure:'structure-filter', surface:'surface-filter', color:'color-filter'};
const colors = {'Quiet Luxury':['#e5ded2','#594d3f'],'Clean Girl':['#e8e8df','#4b5045'],'Parisian Chic':['#eaded7','#674d43'],'Romantic Feminine':['#efdee1','#855565'],'Eclectic Maximalist':['#e0dfb9','#5b602e'],'Athletic Luxe':['#dce5de','#365b4c'],'Going Out':['#dcd8e6','#594969'],'Cool Girl Streetwear':['#dfe4e7','#40545e'],'Dark Romance':['#ded3d8','#694754'],'Coastal / Boho':['#e6e0cf','#68563f']};
function tags(values) { return values.map(value => `<span class="tag">${esc(value)}</span>`).join(''); }
function safeLink(url) { try { return ['http:', 'https:'].includes(new URL(url).protocol) ? esc(url) : '#'; } catch { return '#'; } }
function priceLabel(brand) { return brand.priceVerified ? esc(brand.priceTier) : 'Price under review'; }
function namePrice(brand) { return `<span class="name-price" aria-label="${brand.priceVerified ? 'Price tier: ' + esc(brand.priceTier) : 'Price under review'}">${priceLabel(brand)}</span>`; }
function syncUrl() {
  const next = new URLSearchParams(location.search);
  [...Object.keys(filters), 'view', 'sort'].forEach(key => next.delete(key));
  Object.entries(filters).forEach(([key, value]) => { if (value && key !== 'q') next.set(key, value); });
  if (view !== 'grid') next.set('view', view);
  if (sort !== 'name') next.set('sort', sort);
  const query = next.toString();
  try { history.replaceState(null, '', location.pathname + (query ? '?' + query : '') + location.hash); } catch {}
}
function renderWorlds() {
  $('#aesthetic-filter').innerHTML = ['', ...catalog.worlds].map(world => {
    const count = world ? catalog.brands.filter(b => b.worlds.includes(world)).length : catalog.brands.length;
    return `<option value="${esc(world)}"${filters.world === world ? ' selected' : ''}>${esc(world || 'All aesthetics')} · ${count}</option>`;
  }).join('');
}
function profileHref(id) {
  return '/brands/' + encodeURIComponent(id) + '/?from=' + encodeURIComponent(location.pathname + location.search + location.hash);
}
function renderFeatured() {
  $('#featured-brands').hidden = Object.values(filters).some(Boolean);
  $('#featured-grid').innerHTML = (window.FeaturedBrandLooks || []).map(item => {
    const brand = catalog.brands.find(value => value.id === item.id);
    if (!brand) return '';
    const link = `href="${esc(profileHref(brand.id))}" data-brand="${esc(brand.id)}" data-featured="true"`;
    return `<article class="featured-card"><a class="featured-image" ${link} aria-label="View ${esc(brand.name)} brand profile"><img src="${esc(item.image)}" alt="${esc(item.alt)}" width="${item.width}" height="${item.height}" loading="lazy"></a><div class="featured-body"><p class="featured-credit">Outfit image from LuxeMix</p><div class="name-and-price"><h3><a ${link}>${esc(brand.name)}</a></h3>${namePrice(brand)}</div><p>${item.count} ${item.count === 1 ? 'look featuring' : 'looks featuring'} ${esc(brand.name)} pieces</p><a class="profile-cta" ${link}>View brand profile <span aria-hidden="true">→</span></a></div></article>`;
  }).join('');
}
function brandCard(brand) {
  const [cover, ink] = colors[brand.worlds[0]] || ['#e5ded2','#594d3f'];
  return `<article class="brand-card" data-record="${esc(brand.id)}">
    <a class="brand-cover ${brand.image ? 'has-photo' : ''}" href="${esc(profileHref(brand.id))}" data-brand="${esc(brand.id)}" aria-label="View ${esc(brand.name)} brand profile" style="--cover:${cover};--cover-ink:${ink}">${brand.image ? `<img class="brand-photo" src="${safeLink(brand.image)}" alt="${esc(brand.imageAlt || `Existing style reference for ${brand.name}; not a brand product photo`)}" width="600" height="500" loading="lazy" decoding="async">` : ''}<span class="cover-label">${esc(brand.worlds.join(' · '))}</span><div class="cover-title"><div class="name-and-price"><h3 class="brand-title">${esc(brand.name)}</h3>${namePrice(brand)}</div><span class="photo-caption">${brand.image ? (brand.imageKind === 'brand-product' ? 'From the brand' : 'Style reference') : 'Photo to come'}</span></div></a>
    <div class="brand-body"><div class="brand-meta"><span>${esc(brand.location || 'Explore the collection')}</span></div>
    <p class="brand-description">${esc(brand.description)}</p><div class="tags">${tags(brand.tags['Product strengths'].slice(0, 3))}</div>
    ${brand.name === 'Ille de Cocos' ? '<p class="status-note">Current shop availability unconfirmed</p>' : ''}
    <div class="brand-actions"><a class="profile-cta" href="${esc(profileHref(brand.id))}" data-brand="${esc(brand.id)}" aria-label="View ${esc(brand.name)} brand profile">View brand profile <span aria-hidden="true">→</span></a></div></div></article>`;
}
function renderIndex() {
  cardObserver?.disconnect();
  const results = logic.select(catalog.brands, filters, sort);
  syncUrl();
  renderWorlds();
  renderFeatured();
  $('#brand-grid').className = 'brand-grid ' + (view === 'grid' ? '' : view);
  $('#brand-grid').innerHTML = results.map(brandCard).join('');
  document.querySelectorAll('.brand-photo').forEach(img => img.addEventListener('error', () => {
    const cover = img.closest('.brand-cover');
    img.remove(); cover.classList.remove('has-photo');
    cover.querySelector('.photo-caption').textContent = 'Photo to come';
  }, {once: true}));
  $('#result-count').textContent = `${results.length} ${results.length === 1 ? 'brand' : 'brands'}${Object.values(filters).some(Boolean) ? ' matching your filters' : ' to explore'}`;
  $('#empty-state').hidden = results.length !== 0;
  $('#filter-chips').innerHTML = Object.entries(filters).filter(([,value]) => value).map(([key,value]) => `<button type="button" class="filter-chip" data-remove="${key}" aria-label="Remove ${esc(value)} filter">${esc(value)} ×</button>`).join('') + (Object.values(filters).some(Boolean) ? '<button type="button" class="filter-chip clear-chip" data-reset>Clear all</button>' : '');
  document.querySelectorAll('[data-view]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.view === view)));
  if ('IntersectionObserver' in window) {
    cardObserver = new IntersectionObserver(entries => entries.forEach(entry => {
      if (!entry.isIntersecting || viewedBrands.has(entry.target.dataset.record)) return;
      const brand = catalog.brands.find(item => item.id === entry.target.dataset.record);
      if (brand) { viewedBrands.add(brand.id); track('brand_view', {...brandEvent(brand), rank: results.indexOf(brand) + 1}); }
      cardObserver.unobserve(entry.target);
    }), {threshold: 0.5});
    document.querySelectorAll('.brand-card').forEach(card => cardObserver.observe(card));
  }
}
function fillControls() {
  for (const [key, field] of Object.entries(logic.fields)) {
    const control = document.getElementById(controls[key]);
    catalog.vocabulary[field].forEach(value => control.add(new Option(value, value)));
  }
  updateControls();
  $('#sort').value = sort;
}
function updateControls() { Object.entries(controls).forEach(([key,id]) => { document.getElementById(id).value = filters[key] || ''; }); }
function showBrand(id, navigate = true) {
  const brand = catalog.brands.find(item => item.id === id);
  if (!brand) return;
  const from = location.pathname + location.search + location.hash;
  try {
    sessionStorage.setItem('bc_aritzia_return', JSON.stringify({
      url: from, query: filters.q, brand: brand.id
    }));
  } catch {}
  if (navigate) location.assign(profileHref(brand.id));
}
function filterEvent(key, value) { track('filter_change', {filter_type: key === 'world' ? 'aesthetic' : key, filter_value: value || 'all', results_count: logic.select(catalog.brands, filters, sort).length}); }
function resetFilters() { filters = logic.readFilters(new URLSearchParams(), catalog); updateControls(); renderIndex(); filterEvent('all', 'reset'); }
$('#filter-form').addEventListener('submit', event => event.preventDefault());
Object.entries(controls).forEach(([key,id]) => document.getElementById(id).addEventListener(key === 'q' ? 'input' : 'change', event => {
  filters[key] = event.target.value; renderIndex();
  if (key === 'q') { clearTimeout(searchTimer); searchTimer = setTimeout(() => track('directory_search', {results_count: logic.select(catalog.brands, filters, sort).length}), 500); }
  else filterEvent(key, filters[key]);
}));
$('#sort').addEventListener('change', event => { sort = event.target.value; renderIndex(); track('sort_change', {sort_value: sort}); });
document.addEventListener('click', event => {
  const button = event.target.closest('button,a');
  if (!button) return;
  if (button.hasAttribute('data-world')) { filters.world = button.dataset.world; renderIndex(); filterEvent('aesthetic', filters.world); }
  if (button.hasAttribute('data-remove')) { const key = button.dataset.remove; filters[key] = ''; updateControls(); renderIndex(); filterEvent(key, 'removed'); }
  if (button.hasAttribute('data-reset')) resetFilters();
  if (button.dataset.view) { view = button.dataset.view; renderIndex(); track('view_change', {view_name: view}); }
  if (button.dataset.brand) {
    const modified = event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button > 0;
    if (!modified) event.preventDefault();
    showBrand(button.dataset.brand, !modified);
    if (button.dataset.featured) {
      const brand = catalog.brands.find(item => item.id === button.dataset.brand);
      if (brand) track('featured_brand_click', {...brandEvent(brand), link_type: 'brand_profile'});
    }
  }
  if (button.dataset.featuredStep) $('#featured-grid').scrollBy({left: Number(button.dataset.featuredStep) * $('#featured-grid').clientWidth * .86, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth'});
  if (button.hasAttribute('data-page')) window.scrollTo({top:0, behavior:'instant'});
});
fillControls(); renderIndex();
const scrollMilestones = new Set();
window.addEventListener('scroll', () => {
  const available = document.documentElement.scrollHeight - window.innerHeight;
  if (available <= 0) return;
  const percent = Math.round(window.scrollY / available * 100);
  [25, 50, 75, 100].forEach(value => { if (percent >= value && !scrollMilestones.has(value)) { scrollMilestones.add(value); track('scroll_depth', {percent: value}); } });
}, {passive: true});
