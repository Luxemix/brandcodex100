/* Read public outfit records from LuxeMix, refreshed at most five minutes apart. */
window.WorkwearReady = (async () => {
  'use strict';
  const track = document.getElementById('wwTrack');
  const message = document.getElementById('workwear-feed-status');
  const version = Math.floor(Date.now() / 300000);
  function load(name) {
    return new Promise((resolve, reject) => {
      const script = document.createElement('script');
      const timeout = setTimeout(() => {script.remove(); reject(Error('Feed timeout'));}, 5000);
      script.src = 'https://www.luxemix.com/lookbook/' + name + '?feed=' + version;
      script.onload = () => {clearTimeout(timeout); resolve();};
      script.onerror = () => {clearTimeout(timeout); reject(Error('Feed unavailable'));};
      document.head.append(script);
    });
  }
  try {
    await Promise.all([load('lookbook-data.js'), load('lookbook-navigation.js')]);
    const looks = window.WorkwearPublished.select(window.LookbookData, window.LookbookNavigation);
    const html = window.WorkwearPublished.render(looks, window.LookbookNavigation);
    track.innerHTML = html;
    track.setAttribute('aria-label', looks.length + ' workwear looks');
    document.getElementById('workwear-look-count').textContent = looks.length + ' published looks · Newest first';
    message.textContent = '';
    window.WorkwearFeedStatus = {state:'current', ids:looks.map(look => look.id)};
  } catch {
    message.textContent = 'Showing saved looks. ';
    const latest = document.createElement('a');
    latest.href = 'https://www.luxemix.com/lookbook/?from=brand-codex-workwear#/looks?collection=workwear-edit';
    latest.textContent = 'Browse the latest Workwear looks on LuxeMix →';
    message.append(latest);
    window.WorkwearFeedStatus = {state:'fallback'};
  }
  document.dispatchEvent(new Event('workwear:updated'));
})();
