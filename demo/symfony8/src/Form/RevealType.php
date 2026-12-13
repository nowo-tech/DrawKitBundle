<?php

declare(strict_types=1);

namespace App\Form;

use Nowo\FormKitBundle\Attribute\FormKitConfig;
use Nowo\FormKitBundle\Form\FormOptionsTrait;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * REQ-DEMO-015 / REQ-SEC-005: the member's "reveal my recipient" POST (FormKit form with only its CSRF token). The
 * recipient is fetched on this explicit request, never embedded in another page.
 *
 * @extends AbstractType<null>
 */
#[FormKitConfig('demo')]
final class RevealType extends AbstractType
{
    use FormOptionsTrait;

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_protection' => true, 'csrf_token_id' => 'demo_reveal']);
    }
}
