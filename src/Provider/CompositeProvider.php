<?php

declare(strict_types=1);

namespace Componenta\Event\Provider;

use Psr\EventDispatcher\ListenerProviderInterface;

final class CompositeProvider implements EventTypeAwareProviderInterface
{
    /** @var array<int, ListenerProviderInterface> */
    private(set) array $providers = [];

    /**
     * @param iterable<ListenerProviderInterface> $providers
     */
    public function __construct(iterable $providers = [])
    {
        foreach ($providers as $provider) $this->add($provider);
    }

    public function add(ListenerProviderInterface $provider): self
    {
        $this->providers[] = $provider;
        return $this;
    }

    /**
     * Recursively checks whether the given provider is registered directly
     * or inside any nested CompositeProvider.
     */
    public function contains(ListenerProviderInterface $provider): bool
    {
        foreach ($this->providers as $p) {
            if ($p === $provider) return true;
            if ($p instanceof self && $p->contains($provider)) return true;
        }
        return false;
    }

    /**
     * Returns true if any underlying EventTypeAwareProviderInterface reports
     * listeners for the given event type. Providers that are not event-type-aware
     * cannot be probed without an event instance and are skipped.
     *
     * @param class-string $eventType
     */
    public function has(string $eventType): bool
    {
        foreach ($this->providers as $p) {
            if ($p instanceof EventTypeAwareProviderInterface && $p->has($eventType)) {
                return true;
            }
        }
        return false;
    }

    public function getListenersForEvent(object $event): iterable
    {
        foreach ($this->providers as $provider) {
            yield from $provider->getListenersForEvent($event);
        }
    }
}
