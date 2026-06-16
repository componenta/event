<?php

declare(strict_types=1);

namespace Componenta\Event\Tests\Fixture;

use Psr\EventDispatcher\StoppableEventInterface;

final class StoppableTestEvent implements StoppableEventInterface
{
    public function __construct(public bool $stopped = false) {}

    public function isPropagationStopped(): bool
    {
        return $this->stopped;
    }
}
