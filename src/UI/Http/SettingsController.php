<?php

declare(strict_types=1);

namespace Cms89\Captcha\UI\Http;

use Cms89\Captcha\Application\CaptchaSecret;
use Cms89\Captcha\Application\VerifyTurnstile;
use Cms89\Captcha\CaptchaPlugin;
use Cms89\Captcha\UI\Form\SettingsType;
use Cms89\Captcha\UI\Form\TestConfigurationType;
use Cms89\Cms\Plugins\Contracts\PluginConflict;
use Cms89\Cms\Plugins\Contracts\PluginListContext;
use Cms89\Cms\Plugins\Contracts\PluginManager;
use Cms89\Cms\Shared\Error\UserFacingError;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class SettingsController extends AbstractController
{
    public function __construct(
        private readonly PluginManager $plugins,
        private readonly CaptchaSecret $secrets,
        private readonly CaptchaPlugin $definition,
        private readonly LockFactory $locks,
    ) {
    }

    #[Route('/admin/plugins/captcha', name: 'admin_captcha', methods: ['GET', 'POST'])]
    public function settings(Request $request, ?PluginListContext $list = null): Response
    {
        $context = $list?->parameters() ?? [];
        $plugin = $this->plugins->get('captcha');
        $form = $this->createForm(SettingsType::class, [
            ...$plugin->settings, 'hostnames' => implode("\n", $plugin->settings['hostnames']),
            'secret' => '', 'removeSecret' => false, 'version' => $plugin->version,
        ]);
        $form->handleRequest($request);
        $status = $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->save($form->getData());
                $this->addFlash('success', 'CAPTCHA settings saved.');

                return $this->redirectToRoute('admin_captcha', $context, Response::HTTP_SEE_OTHER);
            } catch (PluginConflict $error) {
                $form->addError(new FormError($error->getMessage()));
                $status = Response::HTTP_CONFLICT;
            } catch (UserFacingError $error) {
                $form->addError(new FormError($error->getMessage()));
            }
        }
        $problem = $this->definition->enableProblem($plugin->settings);

        return $this->render('@Cms89Captcha/settings.html.twig', [
            'plugin' => $plugin, 'form' => $form, 'problem' => $problem,
            'configured' => null === $problem,
            'plugin_context' => $context,
        ], new Response(status: $status, headers: ['Cache-Control' => 'private, no-store']));
    }

    #[Route('/admin/plugins/captcha/test', name: 'admin_captcha_test', methods: ['GET', 'POST'])]
    public function testConfiguration(
        Request $request,
        VerifyTurnstile $verifier,
        ?PluginListContext $list = null,
    ): Response {
        $context = $list?->parameters() ?? [];
        $plugin = $this->plugins->get('captcha');
        $problem = $this->definition->enableProblem($plugin->settings);
        $form = $this->createForm(TestConfigurationType::class, ['version' => $plugin->version], [
            'site_key' => $plugin->settings['siteKey'], 'unavailable' => null !== $problem,
        ]);
        $form->handleRequest($request);
        $status = $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;
        if ($form->isSubmitted() && $form->isValid()) {
            if ($plugin->version !== (int) $form->get('version')->getData()) {
                $form->addError(new FormError('Settings changed. Reload this test and verify the saved configuration again.'));
                $status = Response::HTTP_CONFLICT;
            } elseif (null !== $problem) {
                $form->addError(new FormError($problem));
            } else {
                try {
                    $secret = $this->secrets->get() ?? throw new UserFacingError('The saved secret is unavailable.');
                    $verifier->verify($form->get('captcha')->getData() ?? '', TestConfigurationType::ACTION, $plugin->settings['siteKey'], $plugin->settings['hostnames'], $secret);
                    $this->addFlash('success', 'CAPTCHA test passed. The saved widget, secret, hostname and action were verified. Nothing was sent.');

                    return $this->redirectToRoute('admin_captcha_test', $context, Response::HTTP_SEE_OTHER);
                } catch (\Throwable $error) {
                    $form->addError(new FormError($error instanceof UserFacingError ? $error->getMessage()
                        : 'The verification test could not run. Check the saved secret and retry.'));
                }
            }
        }

        return $this->render('@Cms89Captcha/test.html.twig', ['plugin' => $plugin, 'form' => $form, 'problem' => $problem, 'plugin_context' => $context], new Response(status: $status, headers: ['Cache-Control' => 'private, no-store']));
    }

    private function save(#[\SensitiveParameter] array $data): void
    {
        $replacement = trim($data['secret']);
        if ($data['removeSecret'] && '' !== $replacement) {
            throw new UserFacingError('Choose either a replacement secret or removal of the saved secret.');
        }
        $lock = $this->locks->createLock('captcha.settings', 30);
        if (!$lock->acquire()) {
            throw new UserFacingError('Another CAPTCHA settings change is in progress. Please retry.');
        }
        try {
            $current = $this->plugins->get('captcha');
            if ($current->version !== (int) $data['version']) {
                throw new PluginConflict();
            }
            try {
                $previous = $this->secrets->get();
            } catch (\Throwable) {
                throw new UserFacingError('The saved secret could not be read. Check the server secret storage before changing it.');
            }
            $changesSecret = $data['removeSecret'] || '' !== $replacement;
            $settings = $this->definition->normalizeSettings([
                'siteKey' => $data['siteKey'],
                'hostnames' => preg_split('/[\s,]+/', trim($data['hostnames']), flags: PREG_SPLIT_NO_EMPTY),
                'secretConfigured' => $data['removeSecret'] ? false : ('' !== $replacement || null !== $previous),
                // Secret-only changes must advance the plugin's optimistic version too.
                'secretVersion' => $current->settings['secretVersion'] + (int) $changesSecret,
            ]);
            if ($current->enabled && !$this->definition->isConfigured($settings)) {
                throw new UserFacingError('Disable the CAPTCHA plugin before removing its required settings.');
            }
            try {
                if ($data['removeSecret']) {
                    $this->secrets->remove();
                } elseif ('' !== $replacement) {
                    $this->secrets->set($replacement);
                }
                $this->plugins->configure('captcha', (int) $data['version'], $settings);
            } catch (\Throwable $error) {
                if ($changesSecret) {
                    try {
                        null === $previous ? $this->secrets->remove() : $this->secrets->set($previous);
                    } catch (\Throwable) {
                        throw new UserFacingError('Settings could not be saved and the previous secret could not be restored. Check the server secret storage and save it again.');
                    }
                }
                throw $error instanceof PluginConflict || $error instanceof UserFacingError ? $error : new UserFacingError('CAPTCHA settings could not be saved. Check the server secret storage and retry.');
            }
        } finally {
            $lock->release();
        }
    }
}
