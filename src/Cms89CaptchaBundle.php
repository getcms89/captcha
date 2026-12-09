<?php

declare(strict_types=1);

namespace Cms89\Captcha;

use Cms89\Cms\Plugins\Contracts\PluginBundle;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

final class Cms89CaptchaBundle extends AbstractBundle implements PluginBundle
{
    public function pluginId(): string
    {
        return 'captcha';
    }

    public function prependExtension(ContainerConfigurator $configurator, ContainerBuilder $container): void
    {
        $container->prependExtensionConfig('twig', ['form_themes' => ['@Cms89Captcha/form_theme.html.twig']]);
        // Each check is a request to Cloudflare, made before the form's own limits apply: a network whose tokens
        // Cloudflare keeps refusing waits. Checks that pass are not counted, so busy shared networks are unaffected.
        $container->prependExtensionConfig('framework', ['rate_limiter' => ['cms89_captcha_verification' => [
            'policy' => 'sliding_window', 'limit' => 30, 'interval' => '10 minutes',
        ]]]);
    }

    public function loadExtension(array $config, ContainerConfigurator $configurator, ContainerBuilder $container): void
    {
        $configurator->import('../config/services.php');
    }
}
