<?php

declare(strict_types=1);

namespace Componenta\Event\Tests\Fixture;

use Componenta\Event\Provider\PrioritizedListenerInterface;

final class PrioritizedInvokable implements PrioritizedListenerInterface
{
    public int $priority { get => $this->_priority; }

    public function __construct(
        private readonly int $_priority,
        private readonly \Closure $onInvoke,
    ) {}

    public function __invoke(object $event): void
    {
        ($this->onInvoke)($event);
    }
}
