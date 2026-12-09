<?php

declare(strict_types=1);

namespace Cms89\Captcha\UI\Form;

use Cms89\Cms\Forms\Contracts\PublicForm;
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
        $view->vars['captcha_action'] = $options['action'];
        $view->vars['captcha_language'] = $options['language'];
        // Turnstile writes a language with a hyphen, such as "pt-br", where the translator also takes "pt_BR".
        $view->vars['captcha_widget_language'] = null === $options['language'] ? null : strtolower(str_replace('_', '-', $options['language']));
        $view->vars['captcha_unavailable'] = $options['unavailable'];
        // A token can be spent even when the submission is rejected later.
        $view->vars['value'] = '';
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['label' => false, 'required' => false, 'language' => null, 'unavailable' => false, 'constraints' => [new Assert\Length(max: 2048)]]);
        $resolver->setRequired(['site_key', 'action']);
        $resolver->setAllowedTypes('site_key', 'string');
        // Turnstile's limits for an action. The server refuses a token solved with any other action.
        $resolver->setAllowedValues('action', static fn (mixed $action): bool => is_string($action) && 1 === preg_match('/^[a-zA-Z0-9_-]{1,32}$/D', $action));
        $resolver->setInfo('language', 'The language of the widget and its messages, such as "fr". Null follows the visitor\'s browser.');
        $resolver->setAllowedValues('language', static fn (mixed $language): bool => null === $language || PublicForm::isLanguage($language));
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
