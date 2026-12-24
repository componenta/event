# Componenta Event

![PHP 8.5+](https://img.shields.io/badge/PHP-8.5%2B-blue)
![License MIT](https://img.shields.io/badge/License-MIT-green)
![PSR-14](https://img.shields.io/badge/PSR-14-informational)
![Tests](https://github.com/componenta/event/actions/workflows/tests.yml/badge.svg)

Minimal PSR-14 event dispatcher with prioritized and composite listener providers. Mutable providers with unsubscribe tokens, immutable dispatcher.

**[Русская документация](README.ru.md)**

## Installation

```bash
composer require componenta/event
```

## Requirements

- PHP 8.5+
- `componenta/array` ^1.2 for stable priority sorting.
- `psr/event-dispatcher` ^1.0

## Related Packages

| Package | Why it matters here |
|---|---|
| `psr/event-dispatcher` | Defines the PSR-14 dispatcher and listener-provider interfaces. |
| `componenta/auth` | Can publish authentication and session lifecycle events. |
| `componenta/cqrs` | Can publish command lifecycle events through `EventMiddleware`. |
| `componenta/error-handler` | Can report errors through listeners. |
| `componenta/di` | Can create listeners from the application container. |

## Quick Start

```php
use Componenta\Event\EventDispatcher;
use Componenta\Event\Provider\ListenerProvider;

$provider = new ListenerProvider();
$provider->addListener(UserRegistered::class, fn(UserRegistered $e) => sendWelcomeEmail($e->user));

$dispatcher = new EventDispatcher($provider);
$dispatcher->dispatch(new UserRegistered($user));
```

## Components

### `EventDispatcher`

Final, readonly PSR-14 dispatcher. The provider reference is shared — listeners registered later are visible to all dispatches.

```php
$dispatcher = new EventDispatcher($provider);
$event = $dispatcher->dispatch(new OrderPlaced(...));  // returns the event
$fork  = $dispatcher->withProvider($otherProvider);    // new instance
```

Events implementing `Psr\EventDispatcher\StoppableEventInterface` halt propagation when `isPropagationStopped()` becomes `true`. An already-stopped event skips all listeners. When a provider or listener throws, dispatch stops and the original exception or error reaches the caller.

### `ListenerProvider`

Plain listener registry keyed by the exact concrete event class. Both built-in registries match the registered class name against `$event::class`. Applications that route parent types or interfaces can supply a corresponding PSR-14 listener provider.

`addListener()` returns a token for one registration. The token can be invoked repeatedly and releases its reference to the provider after the first invocation.

```php
$provider = new ListenerProvider();

$off = $provider->addListener(PostPublished::class, $handler);
$off();  // removes the listener

$provider->removeListener(PostPublished::class, $handler);  // bool
$provider->has(PostPublished::class);                       // bool
$provider->contains(PostPublished::class, $handler);        // bool
```

### `PrioritizedProvider`

Listeners are dispatched in priority order. Sorting is lazy and cached. Adding a listener invalidates the cached order.

```php
use Componenta\Event\Provider\PrioritizedProvider;
use Componenta\Event\Provider\SortMode;

$provider = new PrioritizedProvider(mode: SortMode::DESC);   // default
$provider->addListener(CommentPosted::class, $auditHandler, priority: 100);
$provider->addListener(CommentPosted::class, $defaultHandler);  // 0 by default
```

Priorities are resolved in this order: explicit `$priority` argument → `PrioritizedListenerInterface::$priority` → `0`. Listeners with equal priority are dispatched in registration order (stable sort).

`removeListener()` removes the first matching callable in the provider's current order. An unsubscribe token removes its specific registration.

### `PrioritizedListenerInterface`

Invokable listeners can expose their own priority:

```php
use Componenta\Event\Provider\PrioritizedListenerInterface;

final class LogAuditEvent implements PrioritizedListenerInterface
{
    public int $priority { get => 1000; }

    public function __invoke(AuditEvent $event): void { /* ... */ }
}

$provider->addListener(AuditEvent::class, new LogAuditEvent());  // priority 1000 from interface
```

### `CompositeProvider`

Aggregates multiple providers into one. `contains()` checks nested composites, and `has()` works across `EventTypeAwareProviderInterface` children. Registration rejects provider cycles.

```php
use Componenta\Event\Provider\CompositeProvider;

$composite = new CompositeProvider([$coreProvider, $moduleProvider]);
$composite->add($pluginProvider);

$dispatcher = new EventDispatcher($composite);
```

## Bulk Registration

`ListenerProvider` accepts a callable or an iterable of callables for each event class. An invalid group or entry raises `TypeError`. `PrioritizedProvider` also accepts explicit priority pairs and raises `InvalidArgumentException` for invalid groups or entries. Both providers retain registrations made before the failure.

```php
$provider->addListeners([
    PostPublished::class => [$sendDigest, $updateIndex],
    CommentPosted::class => $notifyAuthor,
]);

// Prioritized: [callable, int] pairs or bare callables within one group
$prio->addListeners([
    AuditEvent::class => [
        [$rotateLogs,  100],
        [$persistAudit, 50],
        $defaultLogger,        // priority 0 or from interface
    ],
]);
```

## Patterns

### One-shot listener

```php
$off = null;
$off = $provider->addListener(Booted::class, function (Booted $e) use (&$off) {
    $off();         // unsubscribe before running (re-entrancy safe)
    initialize($e);
});
```

### Scoped subscription

```php
function withTemporaryListener(ListenerProvider $p, string $event, callable $h, callable $block): mixed
{
    $off = $p->addListener($event, $h);
    try { return $block(); }
    finally { $off(); }
}
```

## Reference

| Symbol | Purpose |
|---|---|
| `EventDispatcher` | PSR-14 dispatcher, final readonly |
| `ListenerProvider` | Plain keyed-by-event-class registry |
| `PrioritizedProvider` | Priority-ordered registry with lazy sort |
| `CompositeProvider` | Aggregate of child providers, recursive `contains` |
| `EventTypeAwareProviderInterface` | Contract for providers that expose `has(eventType)` |
| `PrioritizedListenerInterface` | Listener-side priority declaration |
| `SortMode` | `ASC` / `DESC` for `PrioritizedProvider` |

`ListenerProvider` and `PrioritizedProvider` expose `addListener`, `addListeners`, `removeListener`, `contains` and `has`. `addListener` returns an unsubscribe `Closure`. Use `CompositeProvider::add()` to register a child provider.

## License

MIT
