'use strict';
(() => {
    const form = document.getElementById('console-launch');
    if (!form) return;
    const state = document.getElementById('console-state');
    const status = document.getElementById('console-status');
    const button = form.querySelector('button');
    let mounted = false;
    let pending = false;
    async function launch() {
        if (mounted || pending) return;
        pending = true;
        button.disabled = true;
        button.hidden = true;
        status.textContent = 'Requesting console launch…';
        try {
            const response = await fetch(window.location.href, {
                method: 'POST', credentials: 'same-origin', cache: 'no-store',
                referrerPolicy: 'no-referrer', body: new FormData(form)
            });
            if (!response.headers.get('Content-Type')?.includes('application/json')) {
                throw new Error('Unexpected response. Reopen the console page and sign in again.');
            }
            const data = await response.json();
            if (!response.ok) throw new Error(data.error || 'Console launch failed. Wait before trying again.');
            const original = data.JavascriptUrl;
            const url = new URL(original);
            const origins = JSON.parse(form.dataset.origins);
            const providerProxy = /^https:\/\/kvmproxy-[a-z0-9-]+\.reliablesite\.net$/.test(url.origin);
            if (typeof original !== 'string' || url.protocol !== 'https:' || url.username || url.password || url.hash || !(origins.includes(url.origin) || providerProxy)) {
                throw new Error('Unexpected console provider origin. Contact support.');
            }
            // Never remount in this document: DOM removal is not a provider teardown API.
            mounted = true;
            const script = document.createElement('script');
            script.src = original;
            script.dataset.target = 'instant-kvm';
            script.referrerPolicy = 'no-referrer';
            script.onerror = () => {
                state.hidden = false;
                status.textContent = 'Could not load the KVM console. Close this tab, then request a fresh launch.';
            };
            script.onload = () => {
                // Script load is not proof of a connected video session.
                state.hidden = true;
            };
            document.body.appendChild(script);
            status.textContent = 'Loading console…';
        } catch (error) {
            // No logging: URLs and provider payloads are credentials.
            status.textContent = error instanceof TypeError
                ? 'No response received. A launch may have been created. Wait before requesting a fresh launch.'
                : error.message;
            if (!mounted) {
                button.disabled = false;
                button.hidden = false;
                button.textContent = 'Request a fresh launch';
            }
        } finally {
            pending = false;
        }
    }
    form.addEventListener('submit', event => {
        event.preventDefault();
        launch();
    });
    // Opening this page is the explicit action; the server GET never launches.
    launch();
})();
