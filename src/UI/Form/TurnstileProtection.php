<?php

declare(strict_types=1);

namespace Cms89\Captcha\UI\Form;

use Cms89\Captcha\Application\CaptchaSecret;
use Cms89\Captcha\Application\VerificationUnavailable;
use Cms89\Captcha\Application\VerifyTurnstile;
use Cms89\Captcha\CaptchaPlugin;
use Cms89\Cms\Forms\Contracts\ClientNetwork;
use Cms89\Cms\Forms\Contracts\PublicForm;
use Cms89\Cms\Forms\Contracts\PublicFormProtection;
use Cms89\Cms\Plugins\Contracts\PluginManager;
use Cms89\Cms\Shared\Error\UserFacingError;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Asks visitors to pass a Cloudflare Turnstile challenge on every public form while the plugin is enabled.
 * Each form's purpose is the challenge's action, so a token solved for one form is refused by another.
 */
#[AsTaggedItem(priority: 0)]
final readonly class TurnstileProtection implements PublicFormProtection
{
    public const string FIELD = 'captcha';
    public const string TOO_MANY = 'Too many failed verifications from your network. Please wait a few minutes and try again. Nothing was sent.';

    public function __construct(
        private PluginManager $plugins,
        private CaptchaPlugin $definition,
        private CaptchaSecret $secrets,
        private VerifyTurnstile $verifier,
        private TranslatorInterface $translator,
        #[Target('cms89_captcha_verification.limiter')] private RateLimiterFactoryInterface $attempts,
        private RequestStack $requests,
    ) {
    }

    public function buildForm(FormBuilderInterface $group, PublicForm $form): void
    {
        $settings = $this->activeSettings();
        if (null === $settings) {
            return;
        }
        $group->add(self::FIELD, TurnstileType::class, [
            'site_key' => $settings['siteKey'],
            'action' => $form->purpose,
            'language' => $form->language,
            'unavailable' => null !== $this->definition->enableProblem($settings),
        ]);
    }

    public function verify(FormInterface $group, PublicForm $form): ?string
    {
        $settings = $this->activeSettings();
        if (null === $settings) {
            return null;
        }
        $attempts = null;
        try {
            // No field means the plugin was switched on while this form was being built: never let it through unchecked.
            // A problem with the saved setup, such as development keys in production, refuses before any provider call.
            if (!$group->has(self::FIELD) || null !== $this->definition->enableProblem($settings)
                || null === ($secret = $this->secrets->get())) {
                return $this->trans(VerifyTurnstile::UNAVAILABLE, $form);
            }
            $token = $group->get(self::FIELD)->getData();
            $token = is_string($token) ? $token : '';
            // A missing token is refused below without a request. Every other check is a request to Cloudflare:
            // a network that keeps sending tokens Cloudflare refuses waits, while people who pass are never counted.
            // Concurrent requests can pass this check together, but no more of them than the server runs at once.
            if ('' !== trim($token)) {
                $attempts = $this->attempts->create(ClientNetwork::ofAddress($this->requests->getMainRequest()?->getClientIp()));
                if ($attempts->consume(0)->getRemainingTokens() < 1) {
                    return $this->trans(self::TOO_MANY, $form);
                }
            }
            $this->verifier->verify($token, $form->purpose, $settings['siteKey'], $settings['hostnames'], $secret);
        } catch (VerificationUnavailable $unavailable) {
            // Cloudflare could not be asked, so the token was not refused: an outage counts against nobody.
            return $this->trans($unavailable->getMessage(), $form);
        } catch (UserFacingError $refusal) {
            $attempts?->consume();

            return $this->trans($refusal->getMessage(), $form);
        } catch (\Throwable) {
            return $this->trans(VerifyTurnstile::UNAVAILABLE, $form);
        }

        return null;
    }

    /** @return array<string, mixed>|null */
    private function activeSettings(): ?array
    {
        return $this->plugins->isEnabled('captcha') ? $this->plugins->settings('captcha') : null;
    }

    private function trans(string $message, PublicForm $form): string
    {
        return $this->translator->trans($message, domain: 'captcha', locale: $form->language);
    }
}
