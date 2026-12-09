<?php

declare(strict_types=1);

namespace Cms89\Captcha\UI\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class TestConfigurationType extends AbstractType
{
    /** The Turnstile action of the administrator's test, kept apart from every public form's. */
    public const string ACTION = 'captcha_test';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('captcha', TurnstileType::class, ['mapped' => false, 'site_key' => $options['site_key'], 'action' => self::ACTION, 'unavailable' => $options['unavailable']])
            ->add('version', HiddenType::class, ['constraints' => [new Assert\NotBlank(), new Assert\Regex('/^[0-9]{1,10}$/D')]]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_token_id' => 'captcha_test', 'unavailable' => false]);
        $resolver->setRequired('site_key');
        $resolver->setAllowedTypes('site_key', 'string');
        $resolver->setAllowedTypes('unavailable', 'bool');
    }

    public function getBlockPrefix(): string
    {
        return 'captcha_test';
    }
}
