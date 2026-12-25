/* Counts a visit: which page, how long it was really looked at, and taps on WhatsApp or Call.
   Stores nothing on the device. Loaded only while the owner's "visitors" switch is on. */
(function () {
    'use strict';
    var tag = document.currentScript;
    if (!tag || navigator.webdriver || !navigator.sendBeacon || !window.URLSearchParams) return;
    var key = '', abc = 'abcdefghijklmnopqrstuvwxyz0123456789';
    for (var i = 0; i < 20; i++) key += abc[Math.floor(Math.random() * 36)];
    var q = new URLSearchParams(location.search);
    var send = function (path, data) { data.k = key; navigator.sendBeacon('/api/visit/' + path, new URLSearchParams(data)); };

    send('open', { page: tag.dataset.page, post: tag.dataset.post || '', via: (q.get('p') || q.get('utm_source') || '').slice(0, 24), from: document.referrer.slice(0, 500) });

    // Seconds count only while the page is in view and was touched in the last two minutes.
    var seconds = 0, sent = 0, active = Date.now();
    ['pointerdown', 'scroll', 'keydown', 'pointermove'].forEach(function (e) {
        addEventListener(e, function () { active = Date.now(); }, { passive: true, capture: true });
    });
    setInterval(function () {
        if (document.visibilityState === 'visible' && Date.now() - active < 120000) seconds++;
        if (seconds - sent >= 30) report();
    }, 1000);
    function report(action) {
        if (!action && seconds === sent) return;
        sent = seconds;
        send('time', action ? { s: seconds, a: action } : { s: seconds });
    }
    document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'hidden') report(); else active = Date.now(); });
    addEventListener('pagehide', function () { report(); });
    document.addEventListener('click', function (e) {
        var a = e.target.closest && e.target.closest('a[href]');
        if (!a) return;
        if (/^https:\/\/(wa\.me|api\.whatsapp\.com)\/\+?\d/.test(a.href)) report('whatsapp');
        else if (/^tel:/.test(a.href)) report('call');
    }, true);
})();
