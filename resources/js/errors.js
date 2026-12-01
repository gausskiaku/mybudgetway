// What fails in the browser is told to the administrator: script errors,
// refused promises, network failures, files that do not load, blocked content.
// At most 5 per page, each once; never an amount, a form value or a full address.
const seen = new Set();
let leaving = false;
window.addEventListener('pagehide', () => (leaving = true));
window.addEventListener('pageshow', () => (leaving = false));

const nativeFetch = window.fetch.bind(window);

export function reportError(kind, message, place = '') {
    const text = String(message || '').slice(0, 400);
    const key = kind + text + place;
    if (leaving || !text || seen.has(key) || seen.size >= 5) return;
    // Scripts of browser extensions are not ours.
    if (/^(chrome|moz|safari(-web)?)-extension:/.test(place) || text === 'Script error.') return;
    if (/ResizeObserver loop/.test(text)) return;
    seen.add(key);
    const token = document.querySelector('meta[name="csrf-token"]')?.content || window.livewireScriptConfig?.csrf || '';
    nativeFetch('/client-errors', {
        method: 'POST',
        keepalive: true,
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
        body: JSON.stringify({ kind, message: text, place: String(place).slice(0, 300), page: window.location.pathname }),
    }).catch(() => {});
}

window.addEventListener('error', (e) => {
    const t = e.target;
    if (t instanceof HTMLElement) {
        const url = t.currentSrc || t.src || t.href || '';
        if (url) reportError('file', t.tagName.toLowerCase() + ' not loaded: ' + new URL(url, window.location.href).pathname, url);
        return;
    }
    reportError('script', e.message, e.filename ? e.filename + ':' + e.lineno + ':' + e.colno : '');
}, true);
window.addEventListener('unhandledrejection', (e) => {
    const r = e.reason;
    if (r?.name === 'AbortError') return;
    reportError('promise', r?.message || String(r), (r?.stack || '').match(/https?:\/\/[^\s)]+/)?.[0] || '');
});
document.addEventListener('securitypolicyviolation', (e) => {
    if (/^(chrome|moz|safari(-web)?)-extension/.test(e.sourceFile || '') || /extension/.test(e.blockedURI || '')) return;
    reportError('policy', e.effectiveDirective + ' blocked: ' + (e.blockedURI || '').split('?')[0], e.sourceFile || '');
});
// A request of the page that failed: refused by the network, or an answer the page cannot use.
window.fetch = async (input, init) => {
    const url = new URL(input instanceof Request ? input.url : String(input), window.location.href);
    try {
        return await nativeFetch(input, init);
    } catch (e) {
        if (e?.name !== 'AbortError' && navigator.onLine && url.origin === window.location.origin) reportError('network', 'request failed: ' + url.pathname);
        throw e;
    }
};
