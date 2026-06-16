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

        foreach ($this->provider->getListenersForEvent($event) as $listener) {
            $listener($event);
            if ($stoppable && $event->isPropagationStopped()) return $event;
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
