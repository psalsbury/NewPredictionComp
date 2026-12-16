// Link to the PredictionComp iPhone app (Pete, 2026-12-16). Website only: the app loads this same site, so it must
// do nothing there, and it is no use on an Android phone while that app is not public.
(() => {
  if (window.Capacitor || window.__pcStoreLink || /Android/.test(navigator.userAgent)) return;
  window.__pcStoreLink = true;
  const main = document.querySelector('main');
  if (!main) return;
  const p = document.createElement('p');
  p.style.cssText = 'margin:12px 0;text-align:center';
  p.innerHTML = '<a href="https://apps.apple.com/app/id6837495586" target="_blank" rel="noopener" style="display:inline-block"><img src="https://tools.applemediaservices.com/api/badges/download-on-the-app-store/black/en-gb" alt="Download PredictionComp on the App Store" style="height:44px;width:auto"></a>';
  main.prepend(p);
})();
