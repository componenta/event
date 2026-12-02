<?php

declare(strict_types=1);

namespace Componenta\Event;

use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\EventDispatcher\ListenerProviderInterface;
use Psr\EventDispatcher\StoppableEventInterface as Stoppable;

final readonly class EventDispatcher implements EventDispatcherInterface
{
    public function __construct(
        private ListenerProviderInterface $provider,
    ) {
    }

    /**
     * @inheritDoc
     */
    public function dispatch(object $event): object
    {
        if (($stoppable = $event instanceof Stoppable)
            && $event->isPropagationStopped()) {
            return $event;
        }

        /** @var iterable<callable> $listeners PSR-14 providers return type-compatible callables. */
        $listeners = $this->provider->getListenersForEvent($event);
        foreach ($listeners as $listener) {
            if ($stoppable && $event->isPropagationStopped()) {
                break;
            }
            $argument = $event;
            $listener($argument);
            unset($argument);
            if ($stoppable && $event->isPropagationStopped()) {
                break;
            }
        }

        return $event;
    }

    /**
     * @inheritDoc
     */
    public function withProvider(ListenerProviderInterface $provider): EventDispatcherInterface
    {
        return new self($provider);
    }
}
