<?php

declare(strict_types=1);

namespace Cms89\Captcha\UI\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

final class SettingsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('siteKey', TextType::class, ['label' => 'Public site key', 'required' => false, 'empty_data' => '', 'constraints' => [new Assert\Length(max: 128)], 'attr' => ['maxlength' => 128, 'autocomplete' => 'off'], 'help' => 'Create a managed Turnstile widget in Cloudflare. Its site key is public.'])
            ->add('hostnames', TextareaType::class, ['label' => 'Allowed hostnames', 'required' => false, 'empty_data' => '', 'constraints' => [new Assert\Length(max: 5100)], 'attr' => ['rows' => 3, 'maxlength' => 5100, 'placeholder' => "example.com\nwww.example.com"], 'help' => 'One hostname per line, without https://, paths, wildcards or ports. Match the hostnames configured for your Cloudflare widget.'])
            ->add('secret', PasswordType::class, ['label' => 'Secret key', 'required' => false, 'always_empty' => true, 'empty_data' => '', 'constraints' => [new Assert\Length(max: 4096)], 'attr' => ['autocomplete' => 'new-password', 'maxlength' => 4096], 'help' => 'Leave blank to keep the saved secret. It is encrypted outside the database and is never shown again.'])
            ->add('removeSecret', CheckboxType::class, ['label' => 'Remove the saved secret', 'required' => false, 'help' => 'Disable the plugin before removing settings that protect an active form.'])
            ->add('version', HiddenType::class, ['constraints' => [new Assert\NotBlank(), new Assert\Regex('/^[0-9]{1,10}$/D')]]);
    }
}
