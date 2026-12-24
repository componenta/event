<?php

declare(strict_types=1);

use Componenta\Event\EventDispatcher;
use Componenta\Event\Provider\CompositeProvider;
use Componenta\Event\Provider\ListenerProvider;
use Componenta\Event\Tests\Fixture\AnotherEvent;
use Componenta\Event\Tests\Fixture\StoppableTestEvent;
use Componenta\Event\Tests\Fixture\TestEvent;
use Psr\EventDispatcher\ListenerProviderInterface;

describe('EventDispatcher', function () {
    it('propagates the original failure without advancing to later listeners', function (bool $inProvider) {
        $provider = new class ($inProvider) implements ListenerProviderInterface {
            public array $calls = [];
            public readonly Throwable $failure;

            public function __construct(private bool $inProvider)
            {
                $this->failure = $inProvider ? new RuntimeException('provider') : new Error('listener');
            }

            public function getListenersForEvent(object $event): iterable
            {
                yield function (): void {
                    $this->calls[] = 'first';
                    if (!$this->inProvider) {
                        throw $this->failure;
                    }
                };
                if ($this->inProvider) {
                    throw $this->failure;
                }
                $this->calls[] = 'advanced';
            }
        };

        $caught = null;
        try {
            (new EventDispatcher($provider))->dispatch(new TestEvent());
        } catch (RuntimeException|Error $failure) {
            $caught = $failure;
        }

        expect($caught)->toBe($provider->failure)
            ->and($provider->calls)->toBe(['first']);
    })->with(['provider exception' => true, 'listener error' => false]);

    it('leaves the next composite child untouched after propagation stops', function () {
        $first = new ListenerProvider();
        $first->addListener(StoppableTestEvent::class, static function (StoppableTestEvent $event): void {
            $event->stopped = true;
        });
        $next = new class implements ListenerProviderInterface {
            public function getListenersForEvent(object $event): iterable
            {
                throw new LogicException('A stopped event reached the next provider.');
            }
        };
        $dispatcher = new EventDispatcher(new CompositeProvider([$first, $next]));
        $event = new StoppableTestEvent();

        expect($dispatcher->dispatch($event))->toBe($event)
            ->and($event->stopped)->toBeTrue();
    });

    it('returns the same event instance passed in', function () {
        $dispatcher = new EventDispatcher(new ListenerProvider());
        $event = new TestEvent();

        expect($dispatcher->dispatch($event))->toBe($event);
    });

    it('invokes every registered listener with the event instance', function () {
        $received = [];
        $provider = new ListenerProvider();
        $provider->addListener(TestEvent::class, function (TestEvent $e) use (&$received) {
            $received[] = $e;
        });
        $provider->addListener(TestEvent::class, function (TestEvent $e) use (&$received) {
            $received[] = $e;
        });
        $dispatcher = new EventDispatcher($provider);
        $event = new TestEvent();

        $dispatcher->dispatch($event);

        expect($received)->toHaveCount(2)
            ->and($received[0])->toBe($event)
            ->and($received[1])->toBe($event);
    });

    it('invokes listeners in the order the provider yields them', function () {
        $order = [];
        $provider = new ListenerProvider();
        $provider->addListener(TestEvent::class, function () use (&$order) { $order[] = 'first'; });
        $provider->addListener(TestEvent::class, function () use (&$order) { $order[] = 'second'; });
        $provider->addListener(TestEvent::class, function () use (&$order) { $order[] = 'third'; });

        (new EventDispatcher($provider))->dispatch(new TestEvent());

        expect($order)->toBe(['first', 'second', 'third']);
    });

    it('halts propagation when a listener stops the event', function () {
        $calls = [];
        $provider = new ListenerProvider();
        $provider->addListener(StoppableTestEvent::class, function (StoppableTestEvent $e) use (&$calls) {
            $calls[] = 'first';
            $e->stopped = true;
        });
        $provider->addListener(StoppableTestEvent::class, function () use (&$calls) {
            $calls[] = 'second';
        });

        (new EventDispatcher($provider))->dispatch(new StoppableTestEvent());

        expect($calls)->toBe(['first']);
    });

    it('checks propagation after a lazy provider supplies the next listener', function () {
        $provider = new class implements ListenerProviderInterface {
            /** @var list<string> */
            public array $calls = [];

            public function getListenersForEvent(object $event): iterable
            {
                yield function (): void { $this->calls[] = 'first'; };
                $event->stopped = true;
                yield function (): void { $this->calls[] = 'second'; };
                $this->calls[] = 'advanced';
            }
        };
        $event = new StoppableTestEvent();

        expect((new EventDispatcher($provider))->dispatch($event))->toBe($event)
            ->and($provider->calls)->toBe(['first']);
    });

    it('preserves the original event when a listener assigns a reference parameter', function () {
        $event = new TestEvent();
        $received = null;
        $provider = new ListenerProvider();
        $provider->addListener(TestEvent::class, function (TestEvent &$argument): void {
            $argument->tag = 'mutated';
            $argument = new TestEvent();
        });
        $provider->addListener(TestEvent::class, function (TestEvent $argument) use (&$received): void {
            $received = $argument;
        });

        expect((new EventDispatcher($provider))->dispatch($event))->toBe($event)
            ->and($received)->toBe($event)
            ->and($event->tag)->toBe('mutated');
    });

    it('does not invoke any listener when the event is already stopped on entry', function () {
        $called = false;
        $provider = new ListenerProvider();
        $provider->addListener(StoppableTestEvent::class, function () use (&$called) { $called = true; });

        (new EventDispatcher($provider))->dispatch(new StoppableTestEvent(stopped: true));

        expect($called)->toBeFalse();
    });

    it('dispatches events with no registered listeners without error', function () {
        $dispatcher = new EventDispatcher(new ListenerProvider());

        $event = $dispatcher->dispatch(new AnotherEvent());

        expect($event)->toBeInstanceOf(AnotherEvent::class);
    });

    it('withProvider returns a new dispatcher using the given provider', function () {
        $originalProvider = new ListenerProvider();
        $newProvider = new ListenerProvider();
        $newProvider->addListener(TestEvent::class, function (TestEvent $e) { $e->tag = 'from-new'; });

        $dispatcher = new EventDispatcher($originalProvider);
        $replaced = $dispatcher->withProvider($newProvider);

        $event = new TestEvent();
        $replaced->dispatch($event);

        expect($replaced)->not->toBe($dispatcher)
            ->and($event->tag)->toBe('from-new');
    });

    it('withProvider does not mutate the original dispatcher', function () {
        $originalProvider = new ListenerProvider();
        $originalProvider->addListener(TestEvent::class, function (TestEvent $e) { $e->tag = 'original'; });

        $dispatcher = new EventDispatcher($originalProvider);
        $dispatcher->withProvider(new ListenerProvider()); // discarded

        $event = new TestEvent();
        $dispatcher->dispatch($event);

        expect($event->tag)->toBe('original');
    });

    it('completes the current dispatch when a listener unsubscribes itself mid-flight', function () {
        $calls = [];
        $provider = new ListenerProvider();
        $off = null;
        $off = $provider->addListener(TestEvent::class, function () use (&$calls, &$off) {
            $calls[] = 'first';
            $off();
        });
        $provider->addListener(TestEvent::class, function () use (&$calls) {
            $calls[] = 'second';
        });

        (new EventDispatcher($provider))->dispatch(new TestEvent());

        expect($calls)->toBe(['first', 'second']);
    });

    it('does not invoke listeners added during an in-flight dispatch until the next dispatch', function () {
        $calls = [];
        $provider = new ListenerProvider();
        $provider->addListener(TestEvent::class, function () use (&$calls, $provider) {
            $calls[] = 'outer';
            $provider->addListener(TestEvent::class, function () use (&$calls) {
                $calls[] = 'added-during';
            });
        });

        $dispatcher = new EventDispatcher($provider);
        $dispatcher->dispatch(new TestEvent());
        expect($calls)->toBe(['outer']);

        $dispatcher->dispatch(new TestEvent());
        expect($calls)->toBe(['outer', 'outer', 'added-during']);
    });

    it('consumes listeners from any PSR-14 listener provider', function () {
        $spy = new \stdClass();
        $spy->called = false;
        $provider = new class ($spy) implements ListenerProviderInterface {
            public function __construct(private readonly \stdClass $spy) {}
            public function getListenersForEvent(object $event): iterable
            {
                yield function () { $this->spy->called = true; };
            }
        };

        (new EventDispatcher($provider))->dispatch(new TestEvent());

        expect($spy->called)->toBeTrue();
    });
});
