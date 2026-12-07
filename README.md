# CAPTCHA

Optional Cloudflare Turnstile verification for blog comments. It is independent
of AI moderation and the core account/IP flood and duplicate protections.

## Setup

1. Create a managed widget in Cloudflare Turnstile for the site's hostnames.
2. Open **Plugins → CAPTCHA** and save the public site key, allowed hostnames
   (one per line, without a scheme/path/port), and secret key.
3. Open **Test saved configuration** and complete its challenge while disabled.
   This validates the saved secret and hostname without creating a comment or AI check.
4. Enable **CAPTCHA** from Plugins, then try a comment on a published post.
   It cannot be enabled before setup is complete.

The secret is encrypted in Symfony's SodiumVault under
`var/plugin-secrets/<environment>/captcha`, outside the web root and database.
Back up that directory securely with the database. Blank secret input preserves
the saved value. Disable the plugin before removing required settings. Disabling
preserves its settings, secret and existing comments.

Secret replacement and removal advance the plugin settings version through a
nonsecret revision counter. Older settings and test forms are rejected instead
of overwriting a newer key or claiming to test an outdated configuration.

The form extension uses the public `Comments\Contracts\CommentFormExtension`
contract. Core checks run before the extension's explicit server validation, so
blocked floods and duplicates do not make a provider request. Disabled plugins
render no widget and make no verification request. If an enabled plugin loses
its required configuration or the provider is unavailable, new comments remain
blocked with their text preserved. A stale already-open form remains usable when
the administrator disables the plugin; its obsolete token is ignored.

## Validation and assets

The browser loads Cloudflare's exact script URL only on a protected form.
The server makes a bounded HTTPS request using a non-traceable Symfony client.
It sends only the token and secret, never comment text, username, email or IP.
Cloudflare's result must contain boolean success, an explicitly allowed hostname,
and action `blog_comment`. Tokens are single use and expire after five minutes.
No client-side checkbox alone is trusted. The public module handles blocked
scripts, error/expiry callbacks, explicit retry, and browser back/forward-cache
restoration without retaining a spent token.

Assets are plain CSS and JavaScript installed with `bin/console assets:install`;
no Node process is needed at runtime. Strict CSP deployments must allow
`https://challenges.cloudflare.com` for the provider's script and frames, following
Cloudflare's current CSP guidance. Do not proxy or cache its API script.

## Local testing

Cloudflare's documented dummy site/secret pairs work in `dev` and `test` only.
For example, the public site key `1x00000000000000000000AA` and secret
`1x0000000000000000000000000000000AA` always pass. Add `localhost` or `127.0.0.1`
to this plugin's allowed hostnames for local use. Dummy validation returns
`example.com` without an action; that exception is allowed only for an exact
documented dummy pair locally. Production and other environments reject dummy
keys. A database promoted from development remains readable so administrators
can replace them before enabling.

Automated service/HTTP tests use MockHttpClient and the browser tests use a local
provider adapter. They never solve a real challenge or send data to Cloudflare.

References:
- https://developers.cloudflare.com/turnstile/get-started/server-side-validation/
- https://developers.cloudflare.com/turnstile/get-started/client-side-rendering/
- https://developers.cloudflare.com/turnstile/troubleshooting/testing/
- https://developers.cloudflare.com/turnstile/reference/content-security-policy/

The CAPTCHA package requires cms89/plugin-api ^3.0, which provides the comment form and activation-readiness contracts.

## About this repository

This plugin is part of [CMS89](https://github.com/getcms89/cms89), free software under the GNU General Public License v3.0 or later. It is developed in the CMS89 monorepo, in `packages/captcha`; this repository is a read-only copy for Composer, so send issues and pull requests to the monorepo.
