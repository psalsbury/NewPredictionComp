// Link to the PredictionComp iPhone app (Pete, 2026-12-16). Website only: the app loads this same site, so it must
// do nothing there, and it is no use on an Android phone while that app is not public.
// It must not push the page down (Pete, same day): on a wide screen it sits in the spare top-right corner of the
// home page's top panel (signed out). Signed in, it sits at the end of the "Hi, name" strip (.flowstrip), on phones too.
// On other pages, and where there is no room, it goes at the foot of the page. If either panel is renamed, change it here.
(() => {
  if (window.Capacitor || window.__pcStoreLink || /Android/.test(navigator.userAgent)) return;
  window.__pcStoreLink = true;
  const panel = document.querySelector('.herotop .hero'), strip = document.querySelector('.flowstrip'), foot = document.querySelector('footer') || document.querySelector('main');
  if (!foot) return;
  const a = document.createElement('a');
  a.href = 'https://apps.apple.com/app/id6837495586'; a.target = '_blank'; a.rel = 'noopener';
  a.innerHTML = '<img src="https://tools.applemediaservices.com/api/badges/download-on-the-app-store/black/en-gb" alt="Download PredictionComp on the App Store" width="120" height="40" style="display:block">';
  const wide = window.matchMedia('(min-width: 900px)'), room = window.matchMedia('(min-width: 370px) and (max-width: 720px), (min-width: 1001px)');
  const place = () => {
    if (strip && room.matches) {
      a.style.cssText = 'order:3;margin:-8px 0 -8px auto';
      strip.append(a);
    } else if (panel && wide.matches) {
      if (getComputedStyle(panel).position === 'static') panel.style.position = 'relative';
      a.style.cssText = 'position:absolute;top:18px;right:24px;z-index:2';
      panel.append(a);
    } else {
      a.style.cssText = 'display:table;margin:14px auto';
      foot.append(a);
    }
  };
  place();
  for (const m of [wide, room]) m.addEventListener('change', place);
})();
