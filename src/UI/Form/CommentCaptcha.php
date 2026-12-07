<?php

declare(strict_types=1);

namespace Cms89\Captcha\UI\Form;

use Cms89\Captcha\Application\CaptchaSecret;
use Cms89\Captcha\Application\VerifyTurnstile;
use Cms89\Captcha\CaptchaPlugin;
use Cms89\Cms\Comments\Contracts\CommentFormExtension;
use Cms89\Cms\Plugins\Contracts\PluginManager;
use Cms89\Cms\Shared\Error\UserFacingError;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;

#[AutoconfigureTag('comments.form_extension')]
final readonly class CommentCaptcha implements CommentFormExtension
{
    public function __construct(
        private PluginManager $plugins,
        private CaptchaPlugin $definition,
        private CaptchaSecret $secrets,
        private VerifyTurnstile $verifier,
    ) {
    }

    /** @param FormBuilderInterface<mixed> $builder */
    public function buildForm(FormBuilderInterface $builder): void
    {
        if (null !== ($settings = $this->activeSettings())) {
            $builder->add('captcha', TurnstileType::class, ['mapped' => false, 'site_key' => $settings['siteKey'], 'unavailable' => null !== $this->definition->enableProblem($settings)]);
        } else {
            // An already-open form may still carry our old field after the
            // administrator disables the plugin. Ignore only our own token.
            $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
                $data = $event->getData();
                if (is_array($data) && array_key_exists('captcha', $data)) {
                    unset($data['captcha']);
                    $event->setData($data);
                }
            });
        }
    }

    /** @param FormInterface<mixed> $form */
    public function validate(FormInterface $form): void
    {
        $settings = $this->activeSettings();
        if (null === $settings) {
            return;
        }
        if (!$form->has('captcha')) {
            $form->addError(new FormError('Security verification settings changed. Reload the form before submitting.'));

            return;
        }
        try {
            if (!$this->definition->isConfigured($settings)) {
                throw new UserFacingError('Security verification is temporarily unavailable. Your comment has not been posted. Please retry in a moment.');
            }
            $secret = $this->secrets->get();
            if (null === $secret) {
                throw new UserFacingError('Security verification is temporarily unavailable. Your comment has not been posted. Please retry in a moment.');
            }
            $token = $form->get('captcha')->getData();
            $this->verifier->verify(is_string($token) ? $token : '', $settings['siteKey'], $settings['hostnames'], $secret);
        } catch (\Throwable $error) {
            $message = $error instanceof UserFacingError ? $error->getMessage()
                : 'Security verification is temporarily unavailable. Your comment has not been posted. Please retry in a moment.';
            $form->addError(new FormError($message));
        }
    }

    /** @return array<string, mixed>|null */
    private function activeSettings(): ?array
    {
        if (!$this->plugins->isEnabled('captcha')) {
            return null;
        }
        $settings = $this->plugins->settings('captcha');

        return $settings;
    }
}
