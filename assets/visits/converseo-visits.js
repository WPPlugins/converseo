/*
 * HD Visits: first-party page views for Nurture, sent to this site's own REST route.
 *
 * Nothing is stored or sent until consent: before the site's consent signal there is no
 * cookie, no storage and no request, only the current page held in memory. The visitor key
 * is 32 random hex characters with nothing about the person in it.
 *
 * Consent comes from, in order: window.hdVisits.consent(true|false), a configured cookie
 * whose value matches a pattern, a configured global value (e.g. Cookiebot.consent.statistics)
 * or, when neither cookie nor global is configured, any configured consent event.
 */
(function (window) {
    'use strict';
    var document = window.document, navigator = window.navigator || {}, location = window.location;
    var config = window.hdVisitsConfig;
    if (!config || !config.endpoint || window.hdVisits) return;
    var consent = config.consent || {}, cookie = config.cookie || {name: 'hd_vk', days: 365};
    var BOTS = /bot|crawl|spider|slurp|headless|lighthouse|pingdom|uptime|monitor|preview|facebookexternalhit/i;
    var KEY = /^[A-Za-z0-9_-]{16,128}$/, BATCH = 8, CONTEXT = 'hd_visits_ctx';
    var state = {granted: false, manual: null, visitor: '', context: null, contextSent: false,
        queue: [], timer: 0, lastPage: '', loadedAt: Date.now(), booted: false, off: false};

    function excluded() {
        if (navigator.webdriver || BOTS.test(navigator.userAgent || '')) return true;
        if (config.respectDnt && (navigator.doNotTrack === '1' || window.doNotTrack === '1' || navigator.globalPrivacyControl === true)) return true;
        var body = document.body;
        if ((body && /(^|\s)logged-in(\s|$)/.test(body.className || '')) || document.getElementById('wpadminbar')) return true;
        return (config.excludePaths || []).some(function (prefix) { return prefix && location.pathname.indexOf(prefix) === 0; });
    }
    function readCookie(name) {
        var parts = document.cookie ? document.cookie.split(/;\s*/) : [];
        for (var i = 0; i < parts.length; i++) {
            if (parts[i].indexOf(name + '=') !== 0) continue;
            try { return decodeURIComponent(parts[i].slice(name.length + 1)); } catch (e) { return parts[i].slice(name.length + 1); }
        }
        return null;
    }
    function writeCookie(value, seconds) {
        document.cookie = cookie.name + '=' + value + '; Max-Age=' + seconds + '; Path=/; SameSite=Lax' +
            (location.protocol === 'https:' ? '; Secure' : '');
    }
    function readGlobal(path) {
        var value = window, keys = path.split('.');
        for (var i = 0; i < keys.length; i++) {
            if (value === null || value === undefined) return undefined;
            try { value = value[keys[i]]; } catch (e) { return undefined; }
        }
        return value;
    }
    function storage(action, value) {
        try {
            var session = window.sessionStorage;
            if (action === 'get') return session.getItem(CONTEXT);
            if (action === 'set') session.setItem(CONTEXT, value); else session.removeItem(CONTEXT);
        } catch (e) { /* Storage can be blocked; attribution then lasts for this page only. */ }
        return null;
    }
    function allowed() {
        if (consent.mode === 'granted') return true;
        if (state.manual !== null) return state.manual;
        if (consent.cookie) {
            var value = readCookie(consent.cookie), pattern;
            try { pattern = new RegExp(consent.pattern || '.'); } catch (e) { pattern = /^$/; }
            if (value !== null && pattern.test(value)) return true;
        }
        return !!(consent.global && readGlobal(consent.global));
    }
    function randomKey() {
        var bytes = new Uint8Array(16), key = '';
        window.crypto.getRandomValues(bytes);
        for (var i = 0; i < bytes.length; i++) key += (bytes[i] < 16 ? '0' : '') + bytes[i].toString(16);
        return key;
    }
    // Keep utm_* only, so search terms, tokens and email ids never leave the page.
    function cleanUrl(href, sameSite) {
        var url;
        try { url = new URL(href); } catch (e) { return ''; }
        if (url.protocol !== 'https:' && url.protocol !== 'http:') return '';
        var keep = [];
        if (sameSite) url.searchParams.forEach(function (value, key) { if (/^utm_[a-z]+$/i.test(key)) keep.push([key, value]); });
        url.search = new URLSearchParams(keep).toString();
        url.hash = '';
        url.username = url.password = '';
        return url.href.slice(0, 1000);
    }
    function referrer() {
        var value = document.referrer || '', host;
        try { host = new URL(value).host; } catch (e) { return ''; }
        return cleanUrl(value, host === location.host);
    }
    function landingContext() {
        var params = new URL(location.href).searchParams, context = {referrer: referrer(), landing_path: location.pathname.slice(0, 500)};
        ['utm_source', 'utm_medium', 'utm_campaign'].forEach(function (key) {
            var value = params.get(key);
            if (value) context[key] = value.slice(0, 200);
        });
        var cid = params.get('cid');
        if (cid && /^[A-Za-z0-9_-]{1,200}$/.test(cid)) context.cid = cid;
        Object.keys(context).forEach(function (key) { if (!context[key]) delete context[key]; });
        return context;
    }
    // The email token is attribution, not part of the page; drop it from the address bar.
    function stripCid() {
        try {
            var url = new URL(location.href);
            if (!url.searchParams.has('cid')) return;
            url.searchParams.delete('cid');
            window.history.replaceState(window.history.state, '', url.href);
        } catch (e) { /* Leave the address as it is. */ }
    }
    function pageEvent(time) {
        return {url: cleanUrl(location.href, true), path: location.pathname.slice(0, 500),
            title: String(document.title || '').slice(0, 300), referrer: referrer(), occurred_at: new Date(time).toISOString()};
    }
    function transmit(body) {
        try {
            if (navigator.sendBeacon && navigator.sendBeacon(config.endpoint, new window.Blob([body], {type: 'text/plain;charset=UTF-8'}))) return;
        } catch (e) { /* Fall through to fetch. */ }
        try {
            window.fetch(config.endpoint, {method: 'POST', body: body, keepalive: true, credentials: 'same-origin',
                headers: {'Content-Type': 'text/plain;charset=UTF-8'}}).catch(function () {});
        } catch (e) { /* Page views are best effort. */ }
    }
    function flush() {
        window.clearTimeout(state.timer);
        state.timer = 0;
        while (state.granted && state.queue.length) {
            var body = {visitor_key: state.visitor, events: state.queue.splice(0, BATCH)};
            if (!state.contextSent && state.context) body.context = state.context;
            state.contextSent = true;
            transmit(JSON.stringify(body));
        }
    }
    function track(time) {
        if (!state.granted) return;
        var page = location.pathname + location.search;
        if (page === state.lastPage) return;
        state.lastPage = page;
        state.queue.push(pageEvent(time || Date.now()));
        window.clearTimeout(state.timer);
        state.timer = window.setTimeout(flush, state.queue.length >= BATCH ? 0 : 1000);
    }
    function start() {
        var existing = readCookie(cookie.name), saved = null;
        state.granted = true;
        state.visitor = existing && KEY.test(existing) ? existing : randomKey();
        writeCookie(state.visitor, Math.round(cookie.days * 86400));
        // First touch is per browser session: a new email link starts it again.
        try { saved = state.context.cid ? null : JSON.parse(storage('get') || 'null'); } catch (e) { saved = null; }
        if (saved && typeof saved === 'object' && state.visitor === existing) {
            state.context = saved;
            state.contextSent = true;
        } else {
            storage('set', JSON.stringify(state.context));
        }
        track(state.loadedAt);
    }
    function withdraw() {
        state.granted = false;
        state.queue = [];
        state.lastPage = '';
        window.clearTimeout(state.timer);
        writeCookie('', 0);
        storage('remove');
    }
    function evaluate() {
        if (!state.booted || state.off) return;
        var yes = allowed();
        if (yes && !state.granted) start();
        else if (!yes && state.granted) withdraw();
    }
    function onConsentEvent() {
        if (!consent.cookie && !consent.global) state.manual = true;
        window.setTimeout(evaluate, 0);
    }
    function boot() {
        state.booted = true;
        state.loadedAt = Date.now();
        state.context = landingContext();
        stripCid();
        (consent.events || []).forEach(function (name) {
            window.addEventListener(name, onConsentEvent);
            document.addEventListener(name, onConsentEvent);
        });
        // Banners that set a cookie without an event: look again just after any click.
        if (consent.mode !== 'granted' && (consent.cookie || consent.global)) {
            document.addEventListener('click', function () { window.setTimeout(evaluate, 250); }, true);
        }
        window.addEventListener('pagehide', flush);
        document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'hidden') flush(); });
        window.addEventListener('pageshow', function (event) {
            if (!event.persisted) return;
            state.lastPage = '';
            evaluate();
            track();
        });
        evaluate();
    }

    window.hdVisits = {
        consent: function (granted) { state.manual = granted === true; evaluate(); },
        track: function () { track(); },
        flush: flush,
        visitorKey: function () { return state.granted ? state.visitor : ''; }
    };
    state.off = excluded();
    if (state.off) return;
    if (document.prerendering) document.addEventListener('prerenderingchange', boot, {once: true});
    else boot();
})(window);
