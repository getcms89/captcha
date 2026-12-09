let scriptPromise;

// English messages, for a page that does not give its own in the widget's data-messages.
const MESSAGES = {
    checking: 'Checking security verification…',
    complete: 'Verification complete. You can send the form.',
    expired: 'Verification expired. Please complete it again.',
    failed: 'Verification could not be completed. Please retry.',
    timeout: 'Verification timed out. Please retry.',
    required: 'Complete security verification before sending. What you wrote has been kept.',
    blocked:
        'Security verification could not load. Allow Cloudflare verification and retry. What you wrote has been kept.',
};

export function captchaMessages(container) {
    let given = {};
    try {
        given = JSON.parse(container.querySelector('[data-captcha-widget]')?.dataset.messages ?? '{}') ?? {};
    } catch {
        /* Keep the English messages. */
    }
    return Object.fromEntries(
        Object.entries(MESSAGES).map(([key, text]) => [key, typeof given[key] === 'string' ? given[key] : text]),
    );
}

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
    const text = captchaMessages(container);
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
        say(text.checking);
        try {
            widgetId = api.render(widget, {
                sitekey: widget.dataset.siteKey,
                // The form's purpose: the server refuses a token solved for another form.
                action: widget.dataset.action,
                ...(widget.dataset.language ? { language: widget.dataset.language } : {}),
                theme,
                size: container.clientWidth && container.clientWidth < 300 ? 'compact' : 'flexible',
                'response-field': false,
                callback: (value) => {
                    token.value = value;
                    say(text.complete);
                },
                'expired-callback': () => {
                    token.value = '';
                    say(text.expired, true);
                },
                'error-callback': () => {
                    token.value = '';
                    say(text.failed, true);
                },
                'timeout-callback': () => {
                    token.value = '';
                    say(text.timeout, true);
                },
            });
        } catch {
            say(text.failed, true);
        }
    };
    const refresh = () => {
        token.value = '';
        say(text.checking);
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
        say(text.required, true);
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
                    if (status) status.textContent = captchaMessages(container).blocked;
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
