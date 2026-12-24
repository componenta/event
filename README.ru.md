# Componenta Event

![PHP 8.5+](https://img.shields.io/badge/PHP-8.5%2B-blue)
![License MIT](https://img.shields.io/badge/License-MIT-green)
![PSR-14](https://img.shields.io/badge/PSR-14-informational)
![Tests](https://github.com/componenta/event/actions/workflows/tests.yml/badge.svg)

Минимальный PSR-14 event-диспатчер с приоритизированным и композитным провайдерами. Мутабельные провайдеры с токенами отписки, иммутабельный диспатчер.

**[English documentation](README.md)**

## Установка

```bash
composer require componenta/event
```

## Требования

- PHP 8.5+
- `componenta/array` ^1.2 для устойчивой сортировки по приоритету. Учитывайте требования выбранной версии Array к PHP.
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

Для событий с интерфейсом `Psr\EventDispatcher\StoppableEventInterface` обход прекращается, как только `isPropagationStopped()` возвращает `true`. Если событие уже остановлено, диспетчер пропускает всех слушателей. При ошибке провайдера или слушателя диспетчер останавливает обход и передаёт вызывающему коду исходное исключение или ошибку.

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

Слушатели обходятся в порядке приоритета. Сортировка выполняется лениво и кешируется. Добавление слушателя сбрасывает кеш.

```php
use Componenta\Event\Provider\PrioritizedProvider;
use Componenta\Event\Provider\SortMode;

$provider = new PrioritizedProvider(mode: SortMode::DESC);   // по умолчанию
$provider->addListener(CommentPosted::class, $auditHandler, priority: 100);
$provider->addListener(CommentPosted::class, $defaultHandler);  // по умолчанию 0
```

Приоритет берётся в таком порядке: явный аргумент `$priority` → `PrioritizedListenerInterface::$priority` → `0`. При равных приоритетах сохраняется порядок регистрации (стабильная сортировка).

`removeListener()` снимает первую совпавшую регистрацию в текущем порядке провайдера. Токен отписки снимает конкретную регистрацию.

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

`ListenerProvider` принимает для каждого класса событий один обработчик или итерируемую группу обработчиков. При неверной группе или элементе он выбрасывает `TypeError`. `PrioritizedProvider` также принимает пары с явным приоритетом и при неверной группе или элементе выбрасывает `InvalidArgumentException`. В обоих случаях регистрации до ошибки сохраняются.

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

У `ListenerProvider` и `PrioritizedProvider` есть методы `addListener`, `addListeners`, `removeListener`, `contains` и `has`. Метод `addListener` возвращает `Closure` для отписки. Дочерний провайдер регистрируется через `CompositeProvider::add()`.

## Лицензия

MIT
