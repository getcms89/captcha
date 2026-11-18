<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $container->services()->defaults()->autowire()->autoconfigure()
        ->load('Cms89\\Captcha\\', '../src/')
        ->exclude(['../src/Cms89CaptchaBundle.php']);
    // The secret must not be collected by Symfony's traceable development client.
    $container->services()->set('cms89.captcha.http_client', Symfony\Contracts\HttpClient\HttpClientInterface::class)
        ->factory([Symfony\Component\HttpClient\HttpClient::class, 'create'])
        ->args([['timeout' => 5, 'max_duration' => 8, 'max_redirects' => 0]]);
    $container->services()->get(Cms89\Captcha\Infrastructure\Security\ProtectCredentialRequests::class)
        ->arg('$profiler', service('profiler')->nullOnInvalid());
};
