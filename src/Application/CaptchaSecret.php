<?php

declare(strict_types=1);

namespace Cms89\Captcha\Application;

interface CaptchaSecret
{
    public function get(): ?string;

    public function has(): bool;

    public function set(#[\SensitiveParameter] string $secret): void;

    public function remove(): void;
}
