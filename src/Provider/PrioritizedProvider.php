<?php

declare(strict_types=1);

namespace Componenta\Event\Provider;

final class PrioritizedProvider implements EventTypeAwareProviderInterface
{
    /** @var array<class-string, array<int, array{0: callable, 1: int}>> */
    private array $listeners = [];

    private bool $sorted = false;

    private int $nextId = 0;

    /**
     * @param iterable<class-string, callable|array{0: callable, 1: int}|iterable<callable|array{0: callable, 1: int}>> $listeners
     */
    public function __construct(
        iterable $listeners = [],
        public private(set) readonly SortMode $mode = SortMode::DESC,
    ) {
        $this->addListeners($listeners);
    }

    public function getListenersForEvent(object $event): \Generator
    {
        $this->sort();

        foreach ($this->listeners[$event::class] ?? [] as [$listener,]) {
            yield $listener;
        }
    }

    /**
     * Register a listener. Returns an unsubscribe closure.
     *
     * If $priority is null and the listener implements PrioritizedListenerInterface,
     * the priority is read from the listener; otherwise it defaults to 0.
     *
     * @param class-string $eventType
     * @return \Closure(): void
     */
    public function addListener(string $eventType, callable $listener, ?int $priority = null): \Closure
    {
        $priority ??= $listener instanceof PrioritizedListenerInterface
            ? $listener->priority
            : 0;

        $id = $this->nextId++;
        $this->listeners[$eventType][$id] = [$listener, $priority];
        $this->sorted = false;

        return function () use ($eventType, $id): void {
            unset($this->listeners[$eventType][$id]);
            if (empty($this->listeners[$eventType])) {
                unset($this->listeners[$eventType]);
            }
        };
    }

    /**
     * Bulk-register listeners. A group value may be:
     *   - callable (priority from PrioritizedListenerInterface or 0)
     *   - [callable, int] pair (explicit priority)
     *   - iterable of the above
     *
     * @param iterable<class-string, mixed> $listeners
     */
    public function addListeners(iterable $listeners): self
    {
        foreach ($listeners as $eventType => $group) {
            foreach ($this->normalizeGroup($group) as [$listener, $priority]) {
                $this->addListener($eventType, $listener, $priority);
            }
        }
        return $this;
    }

    /**
     * @return iterable<array{0: callable, 1: int|null}>
     */
    private function normalizeGroup(mixed $group): iterable
    {
        if ($this->isPriorityPair($group)) {
            yield [$group[0], $group[1]];
            return;
        }
        if (is_callable($group)) {
            yield [$group, null];
            return;
        }
        if (!is_iterable($group)) {
            throw new \InvalidArgumentException(
                'Listener group must be a callable, a [callable, int] pair, or an iterable of those.'
            );
        }
        foreach ($group as $item) {
            if ($this->isPriorityPair($item)) {
                yield [$item[0], $item[1]];
                continue;
            }
            if (is_callable($item)) {
                yield [$item, null];
                continue;
            }
            throw new \InvalidArgumentException('Invalid listener entry in group.');
        }
    }

    private function isPriorityPair(mixed $value): bool
    {
        return is_array($value)
            && array_is_list($value)
            && count($value) === 2
            && is_callable($value[0])
            && is_int($value[1]);
    }

    /**
     * @param class-string $eventType
     */
    public function removeListener(string $eventType, callable $listener): bool
    {
        if (!isset($this->listeners[$eventType])) return false;

        foreach ($this->listeners[$eventType] as $id => [$registered,]) {
            if ($registered === $listener) {
                unset($this->listeners[$eventType][$id]);
                if (empty($this->listeners[$eventType])) {
                    unset($this->listeners[$eventType]);
                }
                return true;
            }
        }
        return false;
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
        foreach ($this->listeners[$eventType] ?? [] as [$registered,]) {
            if ($registered === $listener) return true;
        }
        return false;
    }

    private function sort(): void
    {
        if ($this->sorted) return;

        $cmp = $this->mode === SortMode::DESC
            ? static fn(array $a, array $b): int => $b[1] <=> $a[1]
            : static fn(array $a, array $b): int => $a[1] <=> $b[1];

        foreach ($this->listeners as &$bucket) {
            uasort($bucket, $cmp); // preserve token ids for unsubscribe
        }
        unset($bucket);

        $this->sorted = true;
    }
}
