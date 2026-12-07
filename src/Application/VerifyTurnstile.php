<?php

declare(strict_types=1);

namespace Cms89\Captcha\Application;

use Cms89\Captcha\CaptchaPlugin;
use Cms89\Cms\Shared\Error\UserFacingError;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class VerifyTurnstile
{
    public function __construct(
        #[Autowire(service: 'cms89.captcha.http_client')] private HttpClientInterface $http,
        #[Autowire('%kernel.environment%')] private string $environment = 'prod',
    ) {
    }

    /** @param list<string> $hostnames */
    public function verify(
        string $token,
        string $siteKey,
        array $hostnames,
        #[\SensitiveParameter] string $secret,
    ): void {
        if ('' === trim($token) || strlen($token) > 2048) {
            throw new UserFacingError('Complete the security verification before submitting your comment.');
        }
        if (!in_array($this->environment, ['dev', 'test'], true)
            && (in_array($siteKey, CaptchaPlugin::TEST_SITE_KEYS, true) || in_array($secret, CaptchaPlugin::TEST_SECRETS, true))) {
            throw new UserFacingError('Security verification is temporarily unavailable. Your comment has not been posted. Please retry in a moment.');
        }
        try {
            $response = $this->http->request('POST', 'https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'body' => ['secret' => $secret, 'response' => $token],
            ]);
            $result = $response->toArray();
        } catch (\Throwable) {
            throw new UserFacingError('Security verification is temporarily unavailable. Your comment has not been posted. Please retry in a moment.');
        }
        if (($result['success'] ?? null) !== true) {
            throw new UserFacingError('Security verification failed or expired. Please complete it again. Your comment has not been posted.');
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
            || 'blog_comment' !== ($result['action'] ?? null)) {
            throw new UserFacingError('Security verification could not be matched to this site. Please reload and try again. Your comment has not been posted.');
        }
    }
}
