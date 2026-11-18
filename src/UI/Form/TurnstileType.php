<?php

declare(strict_types=1);

namespace Cms89\Captcha\UI\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class TurnstileType extends AbstractType
{
    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['captcha_site_key'] = $options['site_key'];
        $view->vars['captcha_unavailable'] = $options['unavailable'];
        // A token can be spent even when the submission is rejected later.
        $view->vars['value'] = '';
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['label' => false, 'required' => false, 'unavailable' => false, 'constraints' => [new Assert\Length(max: 2048)]]);
        $resolver->setRequired('site_key');
        $resolver->setAllowedTypes('site_key', 'string');
        $resolver->setAllowedTypes('unavailable', 'bool');
    }

    public function getParent(): string
    {
        return HiddenType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'cms89_turnstile';
    }
}
