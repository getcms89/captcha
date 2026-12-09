<?php

declare(strict_types=1);

namespace Cms89\Captcha\Application;

use Cms89\Cms\Shared\Error\UserFacingError;

/** Verification could not run, as when Cloudflare cannot be reached: the token was not refused. */
final class VerificationUnavailable extends UserFacingError
{
    public function __construct()
    {
        parent::__construct(VerifyTurnstile::UNAVAILABLE);
    }
}
