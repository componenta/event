# Componenta Event

![PHP 8.4+](https://img.shields.io/badge/PHP-8.4%2B-blue)
![License MIT](https://img.shields.io/badge/License-MIT-green)
![PSR-14](https://img.shields.io/badge/PSR-14-informational)
![Tests](https://img.shields.io/badge/tests-79%20passed-brightgreen)

Минимальный PSR-14 event-диспатчер с приоритизированным и композитным провайдерами. Мутабельные провайдеры с токенами отписки, иммутабельный диспатчер.

**[English documentation](README.md)**

## Установка

```bash
composer require componenta/event
```

## Требования

- PHP 8.4+
- `psr/event-dispatcher` ^1.0

## Связанные пакеты

| Пакет | Зачем нужен здесь |
|---|---|
| `psr/event-dispatcher` | Определяет PSR-14 интерфейсы диспетчера и провайдера слушателей. |
| `componenta/auth` | Может публиковать события входа, отказа, logout и завершения сессий. |
| `componenta/cqrs` | Может использовать события жизненного цикла команд через `EventMiddleware`. |
| `componenta/error-handler` | Может отправлять события или слушателей для логирования и мониторинга ошибок. |
| `componenta/di` | Используется приложением, если слушатели создаются из контейнера. |

## Быстрый старт

```php
use Componenta\Event\EventDispatcher;
use Componenta\Event\Provider\ListenerProvider;

$provider = new ListenerProvider();
$provider->addListener(UserRegistered::class, fn(UserRegistered $e) => sendWelcomeEmail($e->user));

$dispatcher = new EventDispatcher($provider);
$dispatcher->dispatch(new UserRegistered($user));
```

## Компоненты

### `EventDispatcher`

Финальный readonly PSR-14 диспатчер. Ссылка на провайдер общая — слушатели, зарегистрированные позже, видны всем вызовам `dispatch`.

```php
$dispatcher = new EventDispatcher($provider);
$event = $dispatcher->dispatch(new OrderPlaced(...));  // возвращает событие
$fork  = $dispatcher->withProvider($otherProvider);    // новый экземпляр
```

События, реализующие `Psr\EventDispatcher\StoppableEventInterface`, прерывают обход как только `isPropagationStopped()` возвращает `true`. Если событие пришло уже остановленным — листенеры не вызываются вовсе.

### `ListenerProvider`

Реестр слушателей по конкретному классу события. Оба встроенных реестра сопоставляют зарегистрированное имя класса со значением `$event::class`. Для подписок по родительским классам или интерфейсам можно передать диспетчеру другой PSR-14 provider.

`addListener()` возвращает токен одной регистрации. Его можно вызывать повторно. После первого вызова он освобождает ссылку на provider.

```php
$provider = new ListenerProvider();

$off = $provider->addListener(PostPublished::class, $handler);
$off();  // снять подписку

$provider->removeListener(PostPublished::class, $handler);  // bool
$provider->has(PostPublished::class);                       // bool
$provider->contains(PostPublished::class, $handler);        // bool
```

### `PrioritizedProvider`

Слушатели обходятся в порядке приоритета. Сортировка выполняется при первом обращении к классу события. Добавление слушателя сбрасывает кэш только для его класса.

```php
use Componenta\Event\Provider\PrioritizedProvider;
use Componenta\Event\Provider\SortMode;

$provider = new PrioritizedProvider(mode: SortMode::DESC);   // по умолчанию
$provider->addListener(CommentPosted::class, $auditHandler, priority: 100);
$provider->addListener(CommentPosted::class, $defaultHandler);  // по умолчанию 0
```

Приоритет берётся в таком порядке: явный аргумент `$priority` → `PrioritizedListenerInterface::$priority` → `0`. При равных приоритетах сохраняется порядок регистрации (стабильная сортировка).

`removeListener()` снимает самую раннюю из совпадающих регистраций. Чтобы снять конкретную регистрацию одного и того же слушателя, используйте её токен отписки.

### `PrioritizedListenerInterface`

Invokable-листенер может сам объявлять свой приоритет:

```php
use Componenta\Event\Provider\PrioritizedListenerInterface;

final class LogAuditEvent implements PrioritizedListenerInterface
{
    public int $priority { get => 1000; }

    public function __invoke(AuditEvent $event): void { /* ... */ }
}

$provider->addListener(AuditEvent::class, new LogAuditEvent());  // приоритет 1000 из интерфейса
```

### `CompositeProvider`

Объединяет несколько провайдеров в один. `contains()` проверяет вложенные композиты, а `has()` работает через дочерние `EventTypeAwareProviderInterface`. Регистрация отклоняет циклические связи.

```php
use Componenta\Event\Provider\CompositeProvider;

$composite = new CompositeProvider([$coreProvider, $moduleProvider]);
$composite->add($pluginProvider);

$dispatcher = new EventDispatcher($composite);
```

## Массовая регистрация

```php
$provider->addListeners([
    PostPublished::class => [$sendDigest, $updateIndex],
    CommentPosted::class => $notifyAuthor,
]);

// Prioritized: пары [callable, int] или голые callable внутри одной группы
$prio->addListeners([
    AuditEvent::class => [
        [$rotateLogs,  100],
        [$persistAudit, 50],
        $defaultLogger,        // приоритет 0 или из интерфейса
    ],
]);
```

## Паттерны

### Одноразовый листенер

```php
$off = null;
$off = $provider->addListener(Booted::class, function (Booted $e) use (&$off) {
    $off();         // отписываемся до выполнения (безопасно при повторном входе)
    initialize($e);
});
```

### Подписка в ограниченной области

```php
function withTemporaryListener(ListenerProvider $p, string $event, callable $h, callable $block): mixed
{
    $off = $p->addListener($event, $h);
    try { return $block(); }
    finally { $off(); }
}
```

## Справочник

| Символ | Назначение |
|---|---|
| `EventDispatcher` | PSR-14 диспатчер, final readonly |
| `ListenerProvider` | Простой реестр по классу события |
| `PrioritizedProvider` | Реестр с приоритетами и ленивой сортировкой |
| `CompositeProvider` | Композит из дочерних провайдеров, рекурсивный `contains` |
| `EventTypeAwareProviderInterface` | Контракт для провайдеров, умеющих `has(eventType)` |
| `PrioritizedListenerInterface` | Декларация приоритета на стороне листенера |
| `SortMode` | `ASC` / `DESC` для `PrioritizedProvider` |

Все мутабельные провайдеры предоставляют: `addListener`, `addListeners`, `removeListener`, `contains`, `has`. `addListener` возвращает `Closure` для отписки.

## Лицензия

MIT
