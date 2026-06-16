<?php

declare(strict_types=1);

namespace Componenta\Event\Provider;

interface PrioritizedListenerInterface
{
    public int $priority { get; }
}