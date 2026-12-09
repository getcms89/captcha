<?php

declare(strict_types=1);

namespace Cms89\Captcha\Application;

use Cms89\Captcha\CaptchaPlugin;
use Cms89\Cms\Shared\Error\UserFacingError;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class VerifyTurnstile
{
    public const string UNAVAILABLE = 'Security verification is temporarily unavailable. Nothing was sent. Please try again in a moment.';

    public function __construct(
        #[Autowire(service: 'cms89.captcha.http_client')] private HttpClientInterface $http,
        #[Autowire('%kernel.environment%')] private string $environment = 'prod',
    ) {
    }

    /**
     * Check a token with Cloudflare. Refusals are UserFacingErrors in English: callers translate them in the `captcha` domain.
     * A check that could not run, such as when Cloudflare cannot be reached, throws VerificationUnavailable instead.
     *
     * @param string       $action    the action the widget was shown with: a token solved for another form is refused
     * @param list<string> $hostnames
     */
    public function verify(
        string $token,
        string $action,
        string $siteKey,
        array $hostnames,
        #[\SensitiveParameter] string $secret,
    ): void {
        if ('' === trim($token) || strlen($token) > 2048) {
            throw new UserFacingError('Complete the security verification before sending the form.');
        }
        if (!in_array($this->environment, ['dev', 'test'], true)
            && (in_array($siteKey, CaptchaPlugin::TEST_SITE_KEYS, true) || in_array($secret, CaptchaPlugin::TEST_SECRETS, true))) {
            throw new VerificationUnavailable();
        }
        try {
            $response = $this->http->request('POST', 'https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'body' => ['secret' => $secret, 'response' => $token],
            ]);
            $result = $response->toArray();
        } catch (\Throwable) {
            throw new VerificationUnavailable();
        }
        if (($result['success'] ?? null) !== true) {
            throw new UserFacingError('Security verification failed or expired. Please complete it again. Nothing was sent.');
        }
        // Official dummy keys return example.com without an action. This exception
        // is limited to their exact documented key pair in non-production.
        $test = in_array($this->environment, ['dev', 'test'], true) && in_array($siteKey, CaptchaPlugin::TEST_SITE_KEYS, true)
            && in_array($secret, CaptchaPlugin::TEST_SECRETS, true);
        if ($test && 'example.com' === ($result['hostname'] ?? null) && !isset($result['action'])) {
            return;
        }
        $hostname = $result['hostname'] ?? null;
        if (!is_string($hostname) || !in_array(strtolower($hostname), $hostnames, true)
            || $action !== ($result['action'] ?? null)) {
            throw new UserFacingError('Security verification could not be matched to this form. Please reload the page and try again. Nothing was sent.');
        }
    }
}
