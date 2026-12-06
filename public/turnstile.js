let scriptPromise;

export function loadTurnstile(doc = document, browser = window) {
    if (browser.turnstile?.render) return Promise.resolve(browser.turnstile);
    if (scriptPromise) return scriptPromise;
    scriptPromise = new Promise((resolve, reject) => {
        const script = doc.createElement('script');
        script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
        script.async = true;
        const timer = browser.setTimeout(() => {
            script.remove();
            scriptPromise = null;
            reject(new Error('Verification did not load.'));
        }, 10000);
        script.onload = () => {
            browser.clearTimeout(timer);
            if (browser.turnstile?.render) resolve(browser.turnstile);
            else {
                scriptPromise = null;
                reject(new Error('Verification did not load.'));
            }
        };
        script.onerror = () => {
            browser.clearTimeout(timer);
            script.remove();
            scriptPromise = null;
            reject(new Error('Verification did not load.'));
        };
        doc.head.append(script);
    });
    return scriptPromise;
}

export function connectCaptcha(container, api) {
    const token = container.querySelector('[data-captcha-token]');
    const widget = container.querySelector('[data-captcha-widget]');
    const status = container.querySelector('[data-captcha-status]');
    const retry = container.querySelector('[data-captcha-retry]');
    const form = container.closest('form');
    if (!token || !widget || !status || !retry || !form || container.dataset.connected) return;
    container.dataset.connected = 'true';
    let widgetId;
    const scheme = container.ownerDocument.defaultView?.getComputedStyle(container).colorScheme;
    const theme = ['dark', 'light'].includes(scheme) ? scheme : 'auto';
    const say = (message, error = false) => {
        container.dataset.state = error ? 'error' : 'ready';
        status.textContent = message;
        retry.hidden = !error;
    };
    const render = () => {
        token.value = '';
        say('Checking security verification…');
        try {
            widgetId = api.render(widget, {
                sitekey: widget.dataset.siteKey,
                action: 'blog_comment',
                theme,
                size: container.clientWidth && container.clientWidth < 300 ? 'compact' : 'flexible',
                'response-field': false,
                callback: (value) => {
                    token.value = value;
                    say('Verification complete. You can submit your comment.');
                },
                'expired-callback': () => {
                    token.value = '';
                    say('Verification expired. Please complete it again.', true);
                },
                'error-callback': () => {
                    token.value = '';
                    say('Verification could not be completed. Please retry.', true);
                },
                'timeout-callback': () => {
                    token.value = '';
                    say('Verification timed out. Please retry.', true);
                },
            });
        } catch {
            say('Verification could not be completed. Please retry.', true);
        }
    };
    const refresh = () => {
        token.value = '';
        say('Checking security verification…');
        if (widgetId === undefined) {
            render();
            return;
        }
        try {
            api.reset(widgetId);
        } catch {
            try {
                api.remove?.(widgetId);
            } catch {
                /* The old widget may already be disposed. */
            }
            widgetId = undefined;
            widget.replaceChildren();
            render();
        }
    };
    retry.addEventListener('click', refresh);
    form.addEventListener('submit', (event) => {
        if (token.value) return;
        event.preventDefault();
        say('Complete security verification before submitting. Your comment text has been kept.', true);
        retry.focus();
    });
    const browser = container.ownerDocument.defaultView;
    browser?.addEventListener('pageshow', (event) => {
        if (event.persisted) refresh();
    });
    render();
}

export function initializeCaptchas(doc = document, browser = window) {
    const containers = [...doc.querySelectorAll('[data-cms89-captcha]:not([data-unavailable])')];
    if (!containers.length) return;
    const start = () =>
        loadTurnstile(doc, browser)
            .then((api) => containers.forEach((container) => connectCaptcha(container, api)))
            .catch(() => {
                for (const container of containers) {
                    const status = container.querySelector('[data-captcha-status]');
                    const retry = container.querySelector('[data-captcha-retry]');
                    container.dataset.state = 'error';
                    if (status)
                        status.textContent =
                            'Security verification could not load. Allow Cloudflare verification and retry. Your comment text has been kept.';
                    if (retry) {
                        retry.hidden = false;
                        retry.onclick = () => {
                            retry.onclick = null;
                            start();
                        };
                    }
                }
            });
    start();
}

if (typeof document !== 'undefined' && typeof window !== 'undefined') initializeCaptchas();
