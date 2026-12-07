<?php

declare(strict_types=1);

namespace Cms89\Captcha\Infrastructure\Security;

use Cms89\Captcha\Application\CaptchaSecret;
use Cms89\Cms\Shared\Error\UserFacingError;
use Symfony\Bundle\FrameworkBundle\Secrets\SodiumVault;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;

#[AsAlias(CaptchaSecret::class)]
final readonly class VaultCaptchaSecret implements CaptchaSecret
{
    private const NAME = 'CAPTCHA_TURNSTILE_SECRET';

    public function __construct(
        #[Autowire('%kernel.project_dir%/var/plugin-secrets/%kernel.environment%/captcha')] private string $directory,
        private LockFactory $locks,
    ) {
    }

    public function get(): ?string
    {
        try {
            return $this->vault()->reveal(self::NAME);
        } catch (\Throwable) {
            throw new \RuntimeException('The saved CAPTCHA secret could not be read. Check the server secret storage.');
        }
    }

    public function has(): bool
    {
        return array_key_exists(self::NAME, $this->vault()->list());
    }

    public function set(#[\SensitiveParameter] string $secret): void
    {
        $secret = trim($secret);
        if (!preg_match('/^[\x21-\x7e]{8,4096}$/D', $secret)) {
            throw new UserFacingError('Enter a valid secret key without spaces or line breaks.');
        }
        $this->change(function (SodiumVault $vault) use ($secret): void {
            $files = new Filesystem();
            $files->mkdir($this->directory, 0700);
            $files->chmod($this->directory, 0700);
            $vault->generateKeys();
            foreach (glob($this->directory.'/*.private.php') ?: [] as $file) {
                $files->chmod($file, 0600);
            }
            $vault->seal(self::NAME, $secret);
        });
    }

    public function remove(): void
    {
        $this->change(static fn (SodiumVault $vault) => $vault->remove(self::NAME));
    }

    private function change(callable $change): void
    {
        $lock = $this->locks->createLock('captcha.credentials', 30);
        $lock->acquire(true);
        try {
            $change($this->vault());
            if (function_exists('opcache_invalidate')) {
                foreach (glob($this->directory.'/*.php') ?: [] as $file) {
                    opcache_invalidate($file, true);
                }
            }
        } catch (\Throwable) {
            throw new \RuntimeException('The CAPTCHA secret could not be changed. Check the server secret storage permissions.');
        } finally {
            $lock->release();
        }
    }

    private function vault(): SodiumVault
    {
        return new SodiumVault($this->directory);
    }
}
