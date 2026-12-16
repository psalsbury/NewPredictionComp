// Link to the PredictionComp iPhone app (Pete, 2026-12-16). Website only: the app loads this same site, so it must
// do nothing there, and it is no use on an Android phone while that app is not public.
// It must not push the page down (Pete, same day): on a wide screen it sits in the spare top-right corner of the
// home page's top panel (signed out) or welcome panel (signed in); on narrow screens and other pages it goes at the foot of the page.
(() => {
  if (window.Capacitor || window.__pcStoreLink || /Android/.test(navigator.userAgent)) return;
  window.__pcStoreLink = true;
  const panel = document.querySelector('.herotop .hero, .flowwelcome'), foot = document.querySelector('footer') || document.querySelector('main');
  if (!foot) return;
  const a = document.createElement('a');
  a.href = 'https://apps.apple.com/app/id6837495586'; a.target = '_blank'; a.rel = 'noopener';
  a.innerHTML = '<img src="https://tools.applemediaservices.com/api/badges/download-on-the-app-store/black/en-gb" alt="Download PredictionComp on the App Store" width="120" height="40" style="display:block">';
  const wide = window.matchMedia('(min-width: 900px)');
  const place = () => {
    if (panel && wide.matches) {
      if (getComputedStyle(panel).position === 'static') panel.style.position = 'relative';
      a.style.cssText = 'position:absolute;top:18px;right:18px;z-index:2';
      panel.append(a);
    } else {
      a.style.cssText = 'display:table;margin:14px auto';
      foot.append(a);
    }
  };
  place();
  wide.addEventListener('change', place);
})();
