<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Fixtures;

use Closure;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Keeps the dispatched events.
 */
final class RecordingDispatcher implements EventDispatcherInterface
{
    /** @var list<object> */
    public array $events = [];

    /** @var (Closure(object): void)|null a host listener */
    public ?Closure $listener = null;

    public function dispatch(object $event): object
    {
        $this->events[] = $event;
        if ($this->listener instanceof Closure) {
            ($this->listener)($event);
        }

        return $event;
    }

    /**
     * The events of a class.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    public function of(string $class): array
    {
        $found = [];
        foreach ($this->events as $event) {
            if ($event instanceof $class) {
                $found[] = $event;
            }
        }

        return $found;
    }
}
