<?php

declare(strict_types=1);

namespace Componenta\Event\Provider;

use InvalidArgumentException;

final class ListenerProvider implements EventTypeAwareProviderInterface
{
    /** @var array<class-string, array<int, callable>> */
    private array $listeners = [];

    private int $nextId = 0;

    /**
     * @param iterable<class-string, callable|iterable<callable>> $listeners
     */
    public function __construct(iterable $listeners = [])
    {
        $this->addListeners($listeners);
    }

    public function getListenersForEvent(object $event): \Generator
    {
        yield from $this->listeners[$event::class] ?? [];
    }

    /**
     * Register a listener. Returns an unsubscribe closure.
     *
     * @param class-string $eventType
     * @return \Closure(): void
     */
    public function addListener(string $eventType, callable $listener): \Closure
    {
        $id = $this->register($eventType, $listener);
        $owner = $this;

        return static function () use (&$owner, $eventType, $id): void {
            $provider = $owner;
            $owner = null;
            $provider?->removeRegistration($eventType, $id);
        };
    }

    /**
     * Bulk-register listeners. Group value may be a single callable or an iterable of callables.
     *
     * @param iterable<class-string, callable|iterable<callable>> $listeners
     */
    public function addListeners(iterable $listeners): self
    {
        foreach ($listeners as $eventType => $group) {
            $this->registerGroup($eventType, $group);
        }
        return $this;
    }

    /** @param class-string $eventType */
    private function registerGroup(string $eventType, mixed $group): void
    {
        if (is_callable($group)) {
            $this->register($eventType, $group);
            return;
        }
        if (!is_iterable($group)) {
            throw new InvalidArgumentException('Listener group must be callable or iterable.');
        }
        foreach ($group as $listener) {
            if (!is_callable($listener)) {
                throw new InvalidArgumentException('Invalid listener entry in group.');
            }
            $this->register($eventType, $listener);
        }
    }

    /** @param class-string $eventType */
    private function register(string $eventType, callable $listener): int
    {
        $id = $this->nextId++;
        $this->listeners[$eventType][$id] = $listener;
        return $id;
    }

    /**
     * Remove the first matching listener. Returns true if removed.
     *
     * @param class-string $eventType
     */
    public function removeListener(string $eventType, callable $listener): bool
    {
        if (!isset($this->listeners[$eventType])) return false;

        foreach ($this->listeners[$eventType] as $id => $registered) {
            if ($registered === $listener) {
                $this->removeRegistration($eventType, $id);
                return true;
            }
        }
        return false;
    }

    /** @param class-string $eventType */
    private function removeRegistration(string $eventType, int $id): void
    {
        unset($this->listeners[$eventType][$id]);
        if (empty($this->listeners[$eventType])) {
            unset($this->listeners[$eventType]);
        }
    }

    /**
     * @param class-string $eventType
     */
    public function has(string $eventType): bool
    {
        return !empty($this->listeners[$eventType]);
    }

    /**
     * @param class-string $eventType
     */
    public function contains(string $eventType, callable $listener): bool
    {
        foreach ($this->listeners[$eventType] ?? [] as $registered) {
            if ($registered === $listener) return true;
        }
        return false;
    }
}
