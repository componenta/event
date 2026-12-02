<?php

declare(strict_types=1);

namespace Componenta\Event\Provider;

use InvalidArgumentException;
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
        if ($provider === $this || ($provider instanceof self && $provider->contains($this))) {
            throw new InvalidArgumentException('A composite provider cannot contain a provider cycle.');
        }
        $this->providers[] = $provider;
        return $this;
    }

    /**
     * Recursively checks whether the given provider is registered directly
     * or inside any nested CompositeProvider.
     */
    public function contains(ListenerProviderInterface $provider): bool
    {
        $pending = [$this];
        $visited = [];
        while (($composite = array_pop($pending)) !== null) {
            $id = spl_object_id($composite);
            if (isset($visited[$id])) {
                continue;
            }
            $visited[$id] = true;
            foreach ($composite->providers as $child) {
                if ($child === $provider) {
                    return true;
                }
                if ($child instanceof self) {
                    $pending[] = $child;
                }
            }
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

    /** @return iterable<callable> */
    public function getListenersForEvent(object $event): iterable
    {
        foreach ($this->providers as $provider) {
            /** @var iterable<callable> $listeners PSR-14 providers return type-compatible callables. */
            $listeners = $provider->getListenersForEvent($event);
            yield from $listeners;
        }
    }
}
