<?php

declare(strict_types=1);

namespace Componenta\Event\Provider;

use Psr\EventDispatcher\ListenerProviderInterface;

/**
 * Listener provider that can answer whether it holds any listeners
 * for a given event class without a concrete event instance.
 */
interface EventTypeAwareProviderInterface extends ListenerProviderInterface
{
    /**
     * @param class-string $eventType
     */
    public function has(string $eventType): bool;
}
