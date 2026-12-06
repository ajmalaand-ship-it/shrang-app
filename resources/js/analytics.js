const campaignParameters = new Set(['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term']);
const sensitiveProperty = /password|passwd|secret|authorization|api[_-]?key|(?:^|[_-])(?:token|signature|csrf|card_number|cvc|cvv)(?:$|[_-])/i;
const sensitiveElements = [
    'input[type="hidden"]', 'input[type="password"]', 'input[name*="password" i]',
    'input[name*="token" i]', 'input[name*="secret" i]', '[autocomplete^="cc-"]',
    'meta[name="csrf-token"]', 'iframe', '[data-ph-sensitive]', '.ph-no-capture',
    '[href*="token=" i]', '[href*="signature=" i]', '[href*="secret=" i]',
    '[href*="/reset-password/"]', '[src*="token=" i]', '[src*="signature=" i]',
].join(', ');
let started;

export function safeUrl(value, base = window.location.origin) {
    try {
        const url = new URL(value, base);
        if (!['http:', 'https:'].includes(url.protocol)) return '[redacted]';
        url.username = '';
        url.password = '';
        url.hash = '';
        url.pathname = url.pathname
            .replace(/(\/reset-password)\/[^/]+/i, '$1/[redacted]')
            .replace(/(\/email\/verify)\/[^/]+\/[^/]+/i, '$1/[redacted]');
        for (const key of [...url.searchParams.keys()]) {
            if (!campaignParameters.has(key)) url.searchParams.delete(key);
        }
        return url.toString();
    } catch {
        return '[redacted]';
    }
}

// Scrub URL-bearing properties, including referrers, autocapture links and replay metadata.
export function scrub(value, key = '', base) {
    if (value instanceof Date) return value;
    if (Array.isArray(value)) return value.map(item => scrub(item, key, base));
    if (value && typeof value === 'object') {
        return Object.fromEntries(Object.entries(value)
            .filter(([name]) => !sensitiveProperty.test(name))
            .map(([name, item]) => [name.startsWith('http') ? safeUrl(name, base) : name, scrub(item, name, base)]));
    }
    if (typeof value !== 'string') return value;
    if (key === '$elements_chain') {
        return value.replace(/((?:href|src|action)=")([^"\n]*)(")/g, (_, prefix, url, suffix) => prefix + safeUrl(url, base) + suffix);
    }
    if (/^https?:\/\//i.test(value) || /(?:url|href|referrer|action|src)$/i.test(key)) return safeUrl(value, base);
    if (key === '$pathname') return new URL(safeUrl(value, base)).pathname;
    return value;
}

export function analyticsOptions({ host, userId, base, currentUrl = base, referrer = '', onLoaded }) {
    let sdk;
    return {
        api_host: host,
        defaults: '2026-08-30',
        person_profiles: 'identified_only',
        persistence: 'memory',
        disable_persistence: true,
        // Sanitize automatic acquisition properties before they can also reach flag evaluation.
        mask_personal_data_properties: true,
        custom_personal_data_properties: [...new URL(currentUrl).searchParams.keys()].filter(key => !campaignParameters.has(key)),
        save_referrer: false,
        capture_pageview: 'history_change',
        capture_pageleave: true,
        autocapture: {
            css_selector_ignorelist: sensitiveElements.split(', '),
            element_attribute_ignorelist: ['value', 'content', 'data-token', 'data-secret', 'data-api-key', 'data-client-secret'],
        },
        capture_heatmaps: true,
        disable_session_recording: true,
        disable_surveys: true,
        disable_web_experiments: true,
        enable_recording_console_log: false,
        capture_exceptions: false,
        disable_capture_url_hashes: true,
        get_current_url: url => safeUrl(url, base),
        session_recording: {
            maskAllInputs: true,
            blockSelector: sensitiveElements,
            maskTextSelector: '.ph-mask, [id*="lyrics"], [class*="lyrics"], [data-ph-sensitive]',
            recordHeaders: false,
            recordBody: false,
            captureJsonLd: false,
            captureCanvas: { enabled: false },
            maskCapturedNetworkRequestFn: request => ({ ...request, name: safeUrl(request.name, base) }),
        },
        before_send: event => {
            if (!event) return null;
            // This token is PostHog's public ingestion token, required by its protocol.
            const projectToken = event.properties?.token;
            const clean = scrub(event, '', base);
            clean.properties = { ...clean.properties, token: projectToken, platform: 'web', $geoip_disable: true };
            // The SDK also uses acquisition properties for flag requests, outside the event pipeline.
            sdk?.setPersonPropertiesForFlags?.({
                ...clean.properties.$set,
                ...clean.$set,
                $initial_referrer: referrer ? safeUrl(referrer, base) : '$direct',
            }, false);
            return clean;
        },
        loaded: client => {
            sdk = client;
            try {
                const previousUser = client.get_property('$user_id');
                if (previousUser && previousUser !== userId) client.reset(true);
                const safeReferrer = referrer ? safeUrl(referrer, base) : '$direct';
                const referringDomain = referrer ? new URL(safeReferrer).hostname : '$direct';
                client.register({ platform: 'web', $referrer: safeReferrer, $referring_domain: referringDomain });
                client.setPersonPropertiesForFlags?.({
                    $initial_referrer: safeReferrer,
                    $initial_referring_domain: referringDomain,
                }, false);
                if (userId) client.identify(userId);
                onLoaded(client);
            } catch {
                // Never propagate analytics failures into Shrang's page scripts.
            }
        },
    };
}

function clearPreviousPersistence(token, doc, win) {
    const prefix = `ph_${token}_posthog`;
    const legacy = key => key === prefix || key.startsWith(`${prefix}_`) || [
        `__ph_opt_in_out_${token}`, `ph_${token}_window_id`, `ph_${token}_primary_window_exists`,
    ].includes(key);
    for (const name of ['localStorage', 'sessionStorage']) {
        try {
            const store = win[name];
            for (const key of Object.keys(store)) {
                if (legacy(key)) store.removeItem(key);
            }
        } catch { /* Browsers may deny storage access. */ }
    }
    for (const cookie of (doc.cookie || '').split(';')) {
        const key = cookie.split('=', 1)[0].trim();
        if (legacy(key)) {
            doc.cookie = `${key}=; Max-Age=0; Path=/`;
            doc.cookie = `${key}=; Max-Age=0; Path=/; Domain=${win.location.hostname}`;
        }
    }
}

export function startAnalytics({ token, host, document: doc = document, window: win = window, loadSdk = () => import('posthog-js') }) {
    if (started) return started;
    if (/^\/(?:reset-password\/|email\/verify\/)/.test(win.location.pathname || '')) return Promise.resolve();
    if (!token || !doc.querySelector('meta[name="shrang-analytics-user"]')) return Promise.resolve();
    clearPreviousPersistence(token, doc, win);
    let client;
    let loggingOut = false;
    const reset = () => {
        loggingOut = true;
        try { client?.reset(true); } catch { /* Logout must always continue. */ }
    };
    // Observe the existing logout form; never cancel, delay or submit it ourselves.
    doc.addEventListener('submit', event => {
        const form = event.target;
        if (form?.tagName === 'FORM' && new URL(form.action, win.location.origin).pathname === '/logout') reset();
    }, true);
    const userId = doc.querySelector('meta[name="shrang-analytics-user"]').content || null;
    started = Promise.resolve().then(loadSdk).then(({ default: posthog }) => {
        if (loggingOut) return;
        posthog.init(token, analyticsOptions({ host, userId, base: win.location.origin, currentUrl: win.location.href || win.location.origin, referrer: doc.referrer, onLoaded: instance => { client = instance; } }));
    }).catch(() => {
        // Blocked requests, unavailable SDKs and storage failures cannot block Shrang.
    });
    return started;
}
