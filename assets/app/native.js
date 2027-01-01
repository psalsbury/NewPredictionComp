// PredictionComp iPhone app (Pete, 2026-11-20). Does nothing on the website: it only runs when the page is inside the
// app (Capacitor, which loads predictioncomp.com itself). There it:
// * replaces Google's web sign-in (Google blocks that inside apps) with Google's own iPhone sign-in, and adds
//   Sign in with Apple next to it (the App Store requires it beside Google). Both use the site's sign-in APIs.
// * offers reminders on the phone: a local notification 24 hours and 2 hours before the first match you haven't
//   predicted in each matchweek or FA Cup round locks (/?api=app_reminders), rescheduled whenever the app is opened or left, and
//   registers for push notifications: the server sends each player's matchweek results (bin/push_results.php).
// * feels like an app (2026-11-21): a tap on a saved pick, links to other sites open in an in-app browser sheet,
//   sharing uses the iPhone Share sheet, website-only footer links are hidden, and predictions are locked while the
//   phone is offline (Pete: "only allow predictions when the app is online").
// * gives the Home Screen widget its data: a per-player widget token stored in the shared App Group (WidgetBridge).
(() => {
  const C = window.Capacitor;
  if (!C || !C.isNativePlatform || !C.isNativePlatform() || window.__pcNative) return;
  window.__pcNative = true; // the page may include this script twice (home page + player navigation)
  const P = C.Plugins || {}, Social = P.SocialLogin, LN = P.LocalNotifications, Push = P.PushNotifications,
    Haptics = P.Haptics, Share = P.Share, Browser = P.Browser, Widget = P.WidgetBridge;
  const WEB_CLIENT = '368920224445-2kda8mnmsccsg890ttt2iiranrm2j1t7.apps.googleusercontent.com';
  const IOS_CLIENT = '368920224445-1cvoukharum8617el0cgqtt3tja1p68f.apps.googleusercontent.com'; // Google Cloud (PredictionComp project) > iOS client for uk.salsbury.predictioncomp
  const BUNDLE = 'uk.salsbury.predictioncomp';
  // Android (2026-11-21): Google sign-in through Android's own Credential Manager, no Sign in with Apple, and the back
  // gesture handled below.
  const ANDROID = !!(C.getPlatform && C.getPlatform() === 'android');
  // Android 1.3 (2027-01-01) added Firebase, for results notifications, and the widget. Older Android apps have the push
  // plugin but no Firebase, and asking them to register would crash them: the widget plugin tells the two apart.
  const PUSH_OK = !ANDROID || !!(C.isPluginAvailable && C.isPluginAvailable('WidgetBridge'));
  // Which device the reminder card talks about (Pete, 2026-11-24: it said "this phone" on an iPad too).
  // iPads report a Mac user agent, so a touch screen on "Macintosh" means an iPad; Android tablets leave out "Mobile".
  const UA = navigator.userAgent || '';
  const DEVICE = /iPad/.test(UA) || (/Macintosh/.test(UA) && navigator.maxTouchPoints > 1) ? 'iPad'
    : ANDROID && !/Mobile/.test(UA) ? 'tablet' : 'phone';
  document.documentElement.classList.add('in-app');
  window.pcGoogleRequested = true; // home.js: never load Google's web sign-in script in the app
  // the footer's About / Privacy Policy / Contact links go in the Football menu instead
  const addInfoLinks = () => document.querySelectorAll('.footballitems').forEach(m => {
    if (m.querySelector('.pc-info')) return;
    if (LN) {
      const n = document.createElement('a'); n.href = '/?notifications=1'; n.textContent = 'Notifications'; n.className = 'pc-info';
      // on pages that can't talk to the server (no PC.csrf) the link goes to the home page, which opens the switch
      n.addEventListener('click', e => { if (!(window.PC && PC.csrf)) return; e.preventDefault(); const d = n.closest('details'); if (d) d.open = false; notifySettings(); });
      m.append(n);
    }
    for (const [h, t] of [['/about', 'About'], ['/privacy', 'Privacy Policy'], ['/contact', 'Contact']]) {
      const a = document.createElement('a'); a.href = h; a.textContent = t; a.className = 'pc-info'; m.append(a);
    }
  });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', addInfoLinks); else addInfoLinks();

  document.head.insertAdjacentHTML('beforeend', `<style>
.pc-native{display:flex;flex-direction:column;gap:10px;width:100%;max-width:400px}
.pc-native button{display:flex;align-items:center;justify-content:center;gap:10px;width:100%;min-height:46px;border-radius:8px;font:600 16px/1 -apple-system,system-ui,sans-serif;cursor:pointer}
.pc-native .g{background:#fff;color:#1f1f1f;border:1px solid #747775}.pc-native .a{background:#000;color:#fff;border:1px solid #000}
.pc-native svg{width:18px;height:18px;flex:none}
.pc-remind{margin:12px auto;max-width:640px;padding:14px 16px;border-radius:12px;background:#12324a;color:#eef5f8;border:1px solid #2a5b7c;font:15px/1.4 -apple-system,system-ui,sans-serif}
.pc-remind b{display:block;font-size:16px;margin-bottom:4px}.pc-remind div{display:flex;gap:10px;margin-top:10px}
.pc-remind button{flex:1;min-height:40px;border-radius:8px;border:1px solid #7fb8d8;background:transparent;color:inherit;font:600 15px/1 inherit}
.pc-remind button.on{background:#7fe0b0;border-color:#7fe0b0;color:#06243a}
.pc-notify{box-sizing:border-box;width:calc(100% - 40px);max-width:360px;padding:18px;border-radius:14px;background:#12324a;color:#eef5f8;border:1px solid #2a5b7c;font:15px/1.4 -apple-system,system-ui,sans-serif}
.pc-notify::backdrop{background:rgba(0,0,0,.6)}.pc-notify h2{margin:0 0 8px;font-size:18px;color:inherit}.pc-notify p{margin:0 0 12px}
.pc-notify button{display:block;width:100%;min-height:44px;margin:0;border-radius:8px;border:1px solid #7fb8d8;background:transparent;color:inherit;font:600 15px/1 inherit;cursor:pointer}
.pc-notify button+button{margin-top:10px}.pc-notify button.sw{display:flex;align-items:center;justify-content:space-between;padding:0 14px}
.pc-notify .sw i{position:relative;width:46px;height:26px;border-radius:13px;background:#5b7285;flex:none}
.pc-notify .sw i::after{content:'';position:absolute;top:3px;left:3px;width:20px;height:20px;border-radius:50%;background:#fff;transition:left .15s}
.pc-notify .sw[aria-checked="true"] i{background:#2fbf86}.pc-notify .sw[aria-checked="true"] i::after{left:23px}
.in-app .matchodds,.in-app .oddsprices,.in-app .oddskey,.in-app .oddsnote,.in-app .scoreoddspanel,.in-app .resultsodds,.in-app .remindernudge,.in-app #installApp,.in-app .installapp,.in-app [data-install],.in-app [data-install-app],.in-app a[href="/install"]{display:none!important}
/* the website lays Google's invisible button over a drawn one; in the app the native buttons show instead */
/* £1 a match (My Results) stays in the app (Pete, 2026-11-21): show its panel despite the odds rule above */
.in-app #oddsPanel .resultsodds{display:block!important}
.in-app .googleloginwrap{overflow:visible;min-height:0;border-radius:0}.in-app .googlelogin{display:none}.in-app .googlehit{position:static;opacity:1;display:block}
/* no website footer in the app (Pete, 2026-11-22); About, Privacy Policy and Contact are in the Football menu */
.in-app footer{display:none!important}
/* website-only pages (search-engine pages about clubs, fixtures and the Premier League table) stay out of the app */
.in-app .footerlinks a[href="/clubs"],.in-app .footerlinks a[href="/fixtures"],.in-app .footerlinks a[href="/table"]{display:none}
.in-app body{-webkit-user-select:none;user-select:none;-webkit-tap-highlight-color:transparent}.in-app input,.in-app textarea{-webkit-user-select:text;user-select:text}
/* offline: predictions locked until the connection is back */
.pc-offline-bar{position:fixed;left:0;right:0;top:0;z-index:2147483000;padding:calc(env(safe-area-inset-top) + 10px) 16px 10px;background:#b3261e;color:#fff;text-align:center;font:600 15px/1.35 -apple-system,system-ui,sans-serif}
.pc-offline .fixture .score,.pc-offline .fixture input,.pc-offline .fixture button,.pc-offline .scorepickermodal{pointer-events:none!important;opacity:.45}
</style>`);

  const G_ICON = '<svg viewBox="0 0 48 48" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.5 0 6.6 1.2 9.1 3.6l6.8-6.8C35.8 2.4 30.3 0 24 0 14.6 0 6.6 5.4 2.7 13.3l7.9 6.1C12.5 13.6 17.8 9.5 24 9.5z"/><path fill="#4285F4" d="M46.1 24.5c0-1.6-.1-3.1-.4-4.5H24v9h12.4c-.5 2.9-2.2 5.3-4.6 7l7.5 5.8c4.4-4.1 6.8-10.1 6.8-17.3z"/><path fill="#FBBC05" d="M10.6 28.6A14.5 14.5 0 0 1 9.5 24c0-1.6.3-3.2.8-4.6l-7.9-6.1A24 24 0 0 0 0 24c0 3.9.9 7.5 2.6 10.7l8-6.1z"/><path fill="#34A853" d="M24 48c6.5 0 11.9-2.1 15.9-5.8l-7.5-5.8c-2.1 1.4-4.8 2.3-8.4 2.3-6.2 0-11.5-4.2-13.4-9.9l-8 6.1C6.5 42.6 14.6 48 24 48z"/></svg>';
  const A_ICON = '<svg viewBox="0 0 17 20" aria-hidden="true"><path fill="#fff" d="M14.1 10.6c0-2.6 2.1-3.8 2.2-3.9-1.2-1.8-3.1-2-3.7-2-1.6-.2-3.1.9-3.9.9-.8 0-2-.9-3.4-.9C3.6 4.8 2 5.8 1.1 7.4c-1.8 3.2-.5 7.9 1.3 10.5.9 1.3 1.9 2.7 3.2 2.6 1.3-.1 1.8-.8 3.3-.8 1.6 0 2 .8 3.4.8 1.4 0 2.3-1.3 3.2-2.6 1-1.5 1.4-2.9 1.4-3-.1 0-2.8-1.1-2.8-4.3zM11.6 3c.7-.9 1.2-2 1-3.1-1 0-2.2.7-2.9 1.5-.6.7-1.2 1.9-1 3 1.1.1 2.2-.6 2.9-1.4z"/></svg>';

  const cancelled = e => e && (e.code === 'USER_CANCELLED' || /cancel|1001/i.test(e.message || ''));
  const call = (a, d) => (typeof window.api === 'function' ? window.api(a, d) : fetch('/?api=' + a, { method: 'POST', headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(Object.assign({ csrf: (window.PC && PC.csrf) || '' }, d || {})) }).then(async r => { const j = await r.json(); if (!r.ok || !j.ok) throw Error(j.error || 'Something went wrong. Please try again.'); return j; }));
  const signedIn = () => { location.href = (window.PC && PC.afterSignIn) || '/?signed_in=1#predict'; };
  let gInit = null, aInit = null;
  async function google() {
    await (gInit ||= Social.initialize({ google: ANDROID ? { webClientId: WEB_CLIENT } : { iOSClientId: IOS_CLIENT, iOSServerClientId: WEB_CLIENT } }).catch(e => { gInit = null; throw e; }));
    let token;
    try { token = (await Social.login({ provider: 'google', options: {} })).result.idToken; }
    catch (e) { if (cancelled(e)) return; throw Error(`Google sign-in didn't work (${(e && e.message) || 'unknown error'}). Please try again.`); }
    await call('google_login', { credential: token }); signedIn();
  }
  async function apple() {
    await (aInit ||= Social.initialize({ apple: { clientId: BUNDLE } }).catch(e => { aInit = null; throw e; }));
    let r;
    try { r = (await Social.login({ provider: 'apple', options: { scopes: ['name', 'email'] } })).result; }
    catch (e) { if (cancelled(e)) return; throw Error(`Sign in with Apple didn't work (${(e && e.message) || 'unknown error'}). Please try again.`); }
    const p = r.profile || {};
    await call('apple_login', { id_token: r.idToken, name: [p.givenName, p.familyName].filter(Boolean).join(' ') }); signedIn();
  }
  function run(fn, msgEl) {
    return async () => {
      if (msgEl) msgEl.textContent = 'Signing you in…';
      try { await fn(); if (msgEl) msgEl.textContent = ''; } catch (e) { if (msgEl) msgEl.textContent = e.message; else alert(e.message); }
    };
  }
  function renderSignIn() {
    if (!Social) return;
    document.querySelectorAll('#googleButton').forEach(el => {
      if (el.dataset.native) return;
      el.dataset.native = el.dataset.rendered = '1';
      const msg = document.getElementById('authMessage') || el.parentElement.querySelector('.authmessage');
      el.innerHTML = `<div class="pc-native">${ANDROID ? '' : `<button type="button" class="a">${A_ICON}Sign in with Apple</button>`}<button type="button" class="g">${G_ICON}Continue with Google</button></div>`;
      if (!ANDROID) el.querySelector('.a').onclick = run(apple, msg);
      el.querySelector('.g').onclick = run(google, msg);
    });
    // "Link Google account" in the profile: the same native sign-in links Google to the signed-in account.
    document.querySelectorAll('a[href*="auth=google_start"]').forEach(a => {
      if (a.dataset.native) return;
      a.dataset.native = '1';
      a.addEventListener('click', e => { e.preventDefault(); run(google, a.parentElement.querySelector('.authnote'))(); });
    });
  }

  // ---------- Reminders on this device ----------
  const KEY = 'pc-app-reminders'; // 'on' or 'off' once the player has chosen
  const pref = () => { try { return localStorage.getItem(KEY); } catch (e) { return null; } };
  const setPref = v => { try { localStorage.setItem(KEY, v); } catch (e) {} };
  async function schedule() {
    if (!LN || pref() !== 'on') return;
    let r;
    try { r = await fetch('/?api=app_reminders', { credentials: 'same-origin' }).then(x => x.json()); } catch (e) { return; }
    if (!r || !r.ok) return;
    try {
      const pending = (await LN.getPending()).notifications || [];
      if (pending.length) await LN.cancel({ notifications: pending.map(n => ({ id: n.id })) });
      const now = Date.now() + 60000, list = [];
      // Matchweeks use ids 100-131, FA Cup rounds 200-211. A tap opens the page with the missing picks.
      const add = (id, w, what, url) => {
        const kick = Date.parse(w.first_kickoff), picks = `${w.missing} ${w.missing === 1 ? 'pick' : 'picks'} missing`;
        [[24, 'Predictions lock tomorrow', `${what}: ${picks}. ${w.first} kicks off in 24 hours.`],
         [2, 'Last chance to predict', `${what}: ${picks}. ${w.first} kicks off in 2 hours.`]].forEach(([h, title, body], j) => {
          const at = kick - h * 3600000;
          if (at > now) list.push({ id: id + j, title, body, extra: { url }, schedule: { at: new Date(at), allowWhileIdle: true } });
        });
      };
      r.weeks.slice(0, 4).forEach((w, i) => add(100 + i * 10, w, `Matchweek ${w.gameweek}`, '/#predict'));
      (r.cup || []).slice(0, 2).forEach((w, i) => add(200 + i * 10, w, `FA Cup ${w.round}`, '/fa-cup'));
      if (list.length) await LN.schedule({ notifications: list });
    } catch (e) { console.warn('reminders', e); }
  }
  const WHAT = 'A reminder 24 hours and 2 hours before the first match you haven\'t predicted in each matchweek or FA Cup round' + (PUSH_OK ? ', and your points and league place when each matchweek\'s results are in' : '') + '. Nothing else.';
  const BLOCKED = 'Notifications are off for PredictionComp. You can switch them on in your ' + DEVICE + '\'s Settings app' + (ANDROID ? ' (Apps > PredictionComp > Notifications).' : '.');
  async function turnOn() {
    let ok = false;
    try { ok = (await LN.requestPermissions()).display === 'granted'; } catch (e) {}
    setPref(ok ? 'on' : 'off');
    if (ok) { schedule(); registerPush(); }
    return ok;
  }
  async function turnOff() {
    await call('app_push_off', {}); // first: if the server can't be told, the switch stays on
    setPref('off');
    try {
      const pending = (await LN.getPending()).notifications || [];
      if (pending.length) await LN.cancel({ notifications: pending.map(n => ({ id: n.id })) });
    } catch (e) { console.warn('reminders', e); }
  }
  const isOn = async () => { if (pref() !== 'on') return false; try { return (await LN.checkPermissions()).display === 'granted'; } catch (e) { return false; } };
  // The switch (Football menu > Notifications): "No thanks" on the first card used to be final.
  async function notifySettings() {
    if (!LN || document.querySelector('.pc-notify[open]')) return;
    const box = document.createElement('dialog');
    box.className = 'pc-notify';
    box.setAttribute('aria-labelledby', 'pcNotifyTitle');
    box.innerHTML = '<h2 id="pcNotifyTitle">Notifications</h2><p>' + WHAT + '</p><button type="button" class="sw" role="switch" aria-checked="false"><span>On this ' + DEVICE + '</span><i></i></button><p role="status" style="margin:10px 0"></p><button type="button">Close</button>';
    const [sw, close] = box.querySelectorAll('button'), msg = box.querySelector('[role=status]');
    const show = async () => sw.setAttribute('aria-checked', String(await isOn()));
    sw.onclick = async () => {
      sw.disabled = true; msg.textContent = '';
      try {
        if (await isOn()) await turnOff();
        else if (!(await turnOn())) msg.textContent = BLOCKED;
        document.querySelectorAll('.pc-remind').forEach(el => el.remove());
      } catch (e) { msg.textContent = e.message; }
      await show(); sw.disabled = false;
    };
    close.onclick = () => { box.close(); box.remove(); };
    box.addEventListener('close', () => box.remove());
    await show();
    document.body.appendChild(box);
    box.showModal();
  }
  function offerReminders() {
    if (!LN || pref() || !(window.PC && PC.signedIn !== false) || !document.querySelector('#predict, .fixture')) return;
    const box = document.createElement('section');
    box.className = 'pc-remind';
    box.innerHTML = '<b>Notifications on this ' + DEVICE + '?</b>' + WHAT + ' You can change this in the Football menu.<div><button type="button" class="on">Turn on</button><button type="button">No thanks</button></div>';
    const [yes, no] = box.querySelectorAll('button');
    yes.onclick = async () => { const ok = await turnOn(); box.remove(); if (!ok) alert(BLOCKED); };
    no.onclick = () => { setPref('off'); box.remove(); };
    const main = document.querySelector('main') || document.body;
    main.insertBefore(box, main.firstChild);
  }

  if (LN && LN.addListener) LN.addListener('localNotificationActionPerformed', a => {
    const url = a && a.notification && a.notification.extra && a.notification.extra.url;
    if (url === '/fa-cup' && location.pathname !== url) location.href = url;
    else if (url === '/#predict' && location.pathname !== '/') location.href = url;
  });

  // ---------- Push notifications (matchweek results, sent by the server) ----------
  let pushListening = false;
  async function registerPush() {
    if (!Push || !PUSH_OK || pref() !== 'on') return;
    try {
      if (!pushListening) {
        pushListening = true;
        await Push.addListener('registration', t => { if (pref() === 'on') call('app_push_register', { token: t.value, platform: ANDROID ? 'android' : 'ios' }).catch(() => {}); });
        await Push.addListener('registrationError', e => console.warn('push', e));
        await Push.addListener('pushNotificationActionPerformed', () => { if (!/^\/?$/.test(location.pathname)) location.href = '/#predict'; });
      }
      if ((await Push.checkPermissions()).receive !== 'granted' && (await Push.requestPermissions()).receive !== 'granted') return;
      await Push.register(); // a fresh token each launch: tokens can change
    } catch (e) { console.warn('push', e); }
  }

  // ---------- Feels like an app ----------
  const tap = (style = 'LIGHT') => { try { Haptics && Haptics.impact({ style }); } catch (e) {} };
  const offline = () => !navigator.onLine;
  function wrapApi() {
    if (typeof window.api !== 'function' || window.api.__native) return;
    const orig = window.api;
    const wrapped = async (a, d) => {
      if (a === 'save' && offline()) throw Error('You\'re offline. Predictions can only be made when you\'re online.');
      const r = await orig(a, d);
      if (a === 'save') tap('LIGHT');
      return r;
    };
    wrapped.__native = true;
    window.api = wrapped;
  }
  // Links to other sites open in an in-app browser sheet; the app itself stays on predictioncomp.com.
  const external = href => { try { const u = new URL(href, location.href); return /^https?:$/.test(u.protocol) && !/(^|\.)predictioncomp\.com$/.test(u.hostname) ? u.href : null; } catch (e) { return null; } };
  document.addEventListener('click', e => {
    const a = e.target.closest && e.target.closest('a[href]');
    const url = a && external(a.getAttribute('href'));
    if (!url || !Browser) return;
    e.preventDefault();
    if (/^https:\/\/(wa\.me|api\.whatsapp\.com)\//.test(url) && Share) { const t = new URL(url).searchParams.get('text') || ''; Share.share({ text: t, dialogTitle: 'Share' }).catch(() => {}); return; }
    Browser.open({ url, presentationStyle: 'popover' }).catch(() => { location.href = url; });
  }, true);
  const winOpen = window.open;
  window.open = (url, ...rest) => { const ext = external(url || ''); if (ext && Browser) { Browser.open({ url: ext }).catch(() => {}); return null; } return winOpen.call(window, url, ...rest); };
  // Sharing: the iPhone Share sheet (it has Copy too) instead of the website's copy and share buttons.
  if (Share) {
    // Picture cards (app 1.1 on, 2026-12-22): the Share sheet needs a file, so the picture goes in the phone's cache first.
    // App 1.0 has no Filesystem plugin and shares the words alone.
    const FS = C.isPluginAvailable && C.isPluginAvailable('Filesystem') ? P.Filesystem : null;
    const savePicture = async file => {
      const data = await new Promise((ok, no) => { const r = new FileReader(); r.onload = () => ok(String(r.result).split(',')[1]); r.onerror = no; r.readAsDataURL(file); });
      return (await FS.writeFile({ path: 'share/' + file.name, data, directory: 'CACHE', recursive: true })).uri;
    };
    const nativeShare = async data => {
      const d = data || {};
      const files = d.files && FS ? await Promise.all(Array.from(d.files, savePicture)) : undefined;
      try { await Share.share({ title: d.title || 'PredictionComp', text: d.text || '', url: d.url || undefined, files, dialogTitle: 'Share' }); }
      catch (e) { if (!/cancel/i.test((e && e.message) || '')) throw e; }

    };
    try { Object.defineProperty(navigator, 'share', { configurable: true, value: nativeShare }); } catch (e) {}
    try { Object.defineProperty(navigator, 'canShare', { configurable: true, value: data => !(data && data.files) || !!FS }); } catch (e) {}
    if (typeof window.copyText === 'function') window.copyText = async (text, button) => { tap(); await nativeShare({ text }); return true; };
  }
  // Offline: lock predictions and say why, until the connection is back.
  let bar = null;
  function netChanged() {
    const off = offline();
    document.documentElement.classList.toggle('pc-offline', off);
    if (off && !bar) { bar = document.createElement('div'); bar.className = 'pc-offline-bar'; bar.setAttribute('role', 'status'); bar.textContent = 'You\'re offline. Predictions are locked until you\'re back online.'; document.body.appendChild(bar); }
    if (!off && bar) { bar.remove(); bar = null; }
  }
  addEventListener('online', netChanged); addEventListener('offline', netChanged);

  // ---------- Android back gesture (Pete, 2026-11-20: same rule as the games) ----------
  // A dialog open: close it. Somewhere to go back to: go back, as the site's own back links do. On the first page:
  // ask "Leave PredictionComp?" before closing the app.
  const AppP = P.App;
  let leaveBox = null;
  function askLeave() {
    leaveBox = document.createElement('div');
    leaveBox.setAttribute('role', 'dialog'); leaveBox.setAttribute('aria-modal', 'true');
    leaveBox.style.cssText = 'position:fixed;inset:0;z-index:2147483001;display:flex;align-items:center;justify-content:center;padding:24px;background:rgba(0,0,0,.6);font:600 18px/1.35 system-ui,sans-serif';
    leaveBox.innerHTML = '<div style="background:#12324a;color:#fff;border:2px solid #2a5b7c;border-radius:16px;padding:22px 20px 18px;max-width:320px;width:100%;text-align:center"><div style="font-size:21px;font-weight:800;margin-bottom:18px">Leave PredictionComp?</div><div style="display:flex;gap:12px">'
      + '<button type="button" data-v="stay" style="flex:1;font:inherit;font-weight:800;padding:12px;border-radius:10px;border:0;background:#7fe0b0;color:#06243a">Stay</button>'
      + '<button type="button" data-v="leave" style="flex:1;font:inherit;font-weight:800;padding:12px;border-radius:10px;border:2px solid #7fb8d8;background:transparent;color:#fff">Leave</button></div></div>';
    leaveBox.addEventListener('click', e => {
      const b = e.target.closest('button');
      if (b && b.dataset.v === 'leave') { leaveBox.remove(); leaveBox = null; AppP.exitApp(); }
      else if (b || e.target === leaveBox) { leaveBox.remove(); leaveBox = null; }
    });
    document.body.appendChild(leaveBox);
  }
  if (ANDROID && AppP && AppP.addListener) {
    AppP.addListener('backButton', ({ canGoBack }) => {
      if (leaveBox) { leaveBox.remove(); leaveBox = null; return; }
      const open = [...document.querySelectorAll('dialog[open]')].pop();
      if (open) { open.close(); return; }
      const info = document.getElementById('infoModal');
      if (info && !info.hidden) { const x = document.getElementById('infoClose'); if (x) x.click(); else info.hidden = true; return; }
      const menu = document.querySelector('details[open].footballmenu, nav details[open], .playernav details[open]');
      if (menu) { menu.open = false; return; }
      if (canGoBack) history.back(); else askLeave();
    });
  }

  // ---------- Home Screen widget ----------
  async function linkWidget() {
    if (!Widget || !(window.PC && PC.csrf)) return; // other pages have no sign-in check (the server refused: 403)
    try { const r = await call('app_widget_token', {}); if (r && r.ok) await Widget.setToken({ token: r.token || '' }); } catch (e) { console.warn('widget', e); }
  }

  const start = () => {
    wrapApi(); netChanged(); renderSignIn();
    if (new URLSearchParams(location.search).has('notifications')) { history.replaceState(null, '', location.pathname); notifySettings(); }
    else offerReminders();
    schedule(); registerPush(); linkWidget();
    new MutationObserver(renderSignIn).observe(document.body, { childList: true, subtree: true });
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
  document.addEventListener('visibilitychange', () => { if (document.hidden) { schedule(); if (Widget) Widget.refresh().catch(() => {}); } }); // picks saved since: update reminders and the widget
})();
