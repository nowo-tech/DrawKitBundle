<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Fixtures;

use Nowo\DrawKitBundle\Infrastructure\Symfony\Event\DrawAccessCheckEvent;

use function in_array;

/**
 * A host listener of the access check: grants or denies per actor (`grant` / `deny` lists).
 */
final class AccessListener
{
    /** @var list<string> */
    public array $grant = [];

    /** @var list<string> */
    public array $deny = [];

    /** @var list<DrawAccessCheckEvent> */
    public array $seen = [];

    public function onAccessCheck(DrawAccessCheckEvent $event): void
    {
        $this->seen[] = $event;
        if (in_array($event->actor->value, $this->grant, true)) {
            $event->grant();
        }
        if (in_array($event->actor->value, $this->deny, true)) {
            $event->deny();
            $event->grant();
        }
    }
}
