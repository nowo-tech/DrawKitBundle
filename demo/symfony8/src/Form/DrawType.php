<?php

declare(strict_types=1);

namespace App\Form;

use App\Draw\DemoGroup;
use Nowo\FormKitBundle\Attribute\FormKitConfig;
use Nowo\FormKitBundle\Form\FormOptionsTrait;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\Range;

use function array_combine;
use function ucfirst;

/**
 * REQ-DEMO-015: the organizer's FormKit form (CSRF on). Participants, budget, exchange date, mode, couples to keep
 * apart, the redo confirmation and the expected version (the `If-Match` of a JSON API: a stale page gets DRAW_006).
 *
 * @extends AbstractType<array<string, mixed>>
 */
#[FormKitConfig('demo')]
final class DrawType extends AbstractType
{
    use FormOptionsTrait;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $members = [];
        foreach (DemoGroup::MEMBERS as $member) {
            $members[ucfirst($member)] = $member;
        }
        $this->addWithDefaults($builder, 'participants', ChoiceType::class, [
            'label'       => 'Participants',
            'choices'     => $members,
            'multiple'    => true,
            'expanded'    => true,
            'attr'        => ['class' => 'nowo-ui-choice-group nowo-ui-choice-group--inline'],
            'help'        => 'Two or more people. With two or three, everybody can deduce the whole draw (the page warns).',
            'constraints' => [new Count(min: 2)],
        ]);
        $this->addWithDefaults($builder, 'budget', IntegerType::class, [
            'label'       => 'Budget (EUR)',
            'required'    => false,
            'help'        => 'Metadata only: the bundle never handles money.',
            'constraints' => [new Range(min: 0, max: 10000)],
        ]);
        $this->addWithDefaults($builder, 'date', DateType::class, [
            'label'    => 'Exchange date',
            'required' => false,
            'widget'   => 'single_text',
            'input'    => 'string',
            'help'     => false,
        ]);
        $this->addWithDefaults($builder, 'mode', ChoiceType::class, [
            'label'   => 'Mode',
            'choices' => ['Any valid assignment (uniform)' => 'derangement', 'One single loop through everybody' => 'single_cycle'],
            // Modern Web Guidance (forms): two exclusive options are visible radios, not a select.
            'expanded' => true,
            'attr'     => ['class' => 'nowo-ui-choice-group'],
            'help'     => 'A single loop is not uniform over every valid assignment; it is an explicit choice.',
        ]);
        $this->addWithDefaults($builder, 'couples', ChoiceType::class, [
            'label'    => 'Keep these couples apart',
            'choices'  => array_combine(['Alice and Bob', 'Carol and Dan'], ['alice-bob', 'carol-dan']),
            'multiple' => true,
            'expanded' => true,
            'required' => false,
            'attr'     => ['class' => 'nowo-ui-choice-group nowo-ui-choice-group--inline'],
            'help'     => 'Exclusions are checked for feasibility before the draw and are never stored (only a digest).',
        ]);
        $this->addWithDefaults($builder, 'confirm_redraw', CheckboxType::class, [
            'label'    => 'Redo the draw: the current result is invalidated and every member must look again',
            'required' => false,
            'help'     => false,
        ]);
        $this->addWithDefaults($builder, 'expected_version', HiddenType::class, []);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_protection' => true, 'csrf_token_id' => 'demo_draw']);
    }
}
