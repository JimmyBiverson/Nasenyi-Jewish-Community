const analytics = document.querySelector('[data-visitor-analytics]');
const protectedBrowser = navigator.globalPrivacyControl === true || [navigator.doNotTrack, window.doNotTrack].includes('1');

if (analytics && !protectedBrowser) {
    const key = 'nasenyi.analytics-consent';
    const dialog = analytics.querySelector('[data-analytics-dialog]');
    const preferences = analytics.querySelector('[data-analytics-preferences]');
    const send = (data) => fetch(analytics.dataset.visitorAnalytics, {
        method: 'POST', credentials: 'same-origin', keepalive: true,
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(data),
    }).catch(() => {});
    let tracked = false;
    const track = () => {
        if (tracked || !crypto.randomUUID) return;
        tracked = true;
        const campaign = {};
        const search = new URLSearchParams(location.search);
        for (const key of ['source', 'medium', 'campaign']) {
            const value = search.get('utm_' + key);
            if (value && /^[a-z0-9_-]{1,50}$/i.test(value)) campaign[key] = value;
        }
        const referrer = document.referrer ? new URL(document.referrer) : null;
        send({ consent: true, event: crypto.randomUUID(), path: location.pathname,
            referrer: referrer?.origin !== location.origin ? referrer?.hostname : null, ...campaign });
    };

    preferences.hidden = false;
    let choice;
    try { choice = localStorage.getItem(key); } catch { /* The selection still works for this page. */ }
    preferences.addEventListener('click', () => { if (!dialog.open) dialog.showModal(); });
    analytics.querySelectorAll('[data-analytics-choice]').forEach((button) => {
        button.addEventListener('click', () => {
            const next = button.dataset.analyticsChoice;
            try { localStorage.setItem(key, next); } catch { /* Respect the selection for this page. */ }
            dialog.close();
            if (next === 'granted') track();
            else send({ withdraw: true });
        });
    });
    if (choice === 'granted') track();
    else if (!choice) {
        dialog.show();
        dialog.addEventListener('cancel', () => { try { localStorage.setItem(key, 'denied'); } catch {} });
    }
}
