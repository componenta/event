<?php

declare(strict_types=1);

use Componenta\Event\Provider\ListenerProvider;
use Componenta\Event\Provider\PrioritizedProvider;
use Componenta\Event\Tests\Fixture\AnotherEvent;
use Componenta\Event\Tests\Fixture\TestEvent;

describe('ListenerProvider', function () {
    it('rejects a non-iterable listener group without inspecting object properties', function (mixed $group) {
        $provider = new ListenerProvider();
        $first = static fn () => null;

        expect(fn () => $provider->addListeners([TestEvent::class => $first, AnotherEvent::class => $group]))
            ->toThrow(TypeError::class);
        expect($provider->contains(TestEvent::class, $first))->toBeTrue()
            ->and($provider->has(AnotherEvent::class))->toBeFalse();
    })->with([
        'invalid function name' => ['missing_listener_function'],
        'plain object with a callable property' => [(object) ['callback' => 'strlen']],
        'null' => [null],
    ]);

    it('releases the provider when the unsubscribe token is used', function (string $providerClass) {
        $provider = new $providerClass();
        $off = $provider->addListener(TestEvent::class, static fn () => null);
        $reference = \WeakReference::create($provider);
        unset($provider);

        expect($reference->get())->not->toBeNull();
        $off();
        $off();

        expect($reference->get() === null)->toBeTrue();
    })->with([ListenerProvider::class, PrioritizedProvider::class]);

    it('keeps already added listeners when a later bulk entry is invalid', function () {
        $provider = new ListenerProvider();
        $listener = static fn () => null;

        expect(fn () => $provider->addListeners([TestEvent::class => [$listener, 42]]))
            ->toThrow(\TypeError::class);
        expect(iterator_to_array($provider->getListenersForEvent(new TestEvent()), preserve_keys: false))
            ->toBe([$listener]);
    });

    describe('getListenersForEvent', function () {
        it('yields all listeners registered for the event class', function () {
            $provider = new ListenerProvider();
            $a = fn() => null;
            $b = fn() => null;
            $provider->addListener(TestEvent::class, $a);
            $provider->addListener(TestEvent::class, $b);

            $yielded = iterator_to_array($provider->getListenersForEvent(new TestEvent()), preserve_keys: false);

            expect($yielded)->toBe([$a, $b]);
        });

        it('yields nothing when no listeners are registered for the event', function () {
            $provider = new ListenerProvider();

            $yielded = iterator_to_array($provider->getListenersForEvent(new TestEvent()), preserve_keys: false);

            expect($yielded)->toBe([]);
        });

        it('preserves registration order', function () {
            $provider = new ListenerProvider();
            $tags = [];
            $provider->addListener(TestEvent::class, function () use (&$tags) { $tags[] = 'A'; });
            $provider->addListener(TestEvent::class, function () use (&$tags) { $tags[] = 'B'; });
            $provider->addListener(TestEvent::class, function () use (&$tags) { $tags[] = 'C'; });

            foreach ($provider->getListenersForEvent(new TestEvent()) as $listener) {
                $listener(new TestEvent());
            }

            expect($tags)->toBe(['A', 'B', 'C']);
        });

        it('does not return listeners registered for a different event type', function () {
            $provider = new ListenerProvider();
            $provider->addListener(AnotherEvent::class, fn() => null);

            $yielded = iterator_to_array($provider->getListenersForEvent(new TestEvent()), preserve_keys: false);

            expect($yielded)->toBe([]);
        });
    });

    describe('addListener', function () {
        it('returns an unsubscribe closure that removes the listener', function () {
            $provider = new ListenerProvider();
            $off = $provider->addListener(TestEvent::class, fn() => null);

            $off();

            expect($provider->has(TestEvent::class))->toBeFalse();
        });

        it('unsubscribe closure is idempotent', function () {
            $provider = new ListenerProvider();
            $off = $provider->addListener(TestEvent::class, fn() => null);

            $off();
            $off(); // must not throw

            expect($provider->has(TestEvent::class))->toBeFalse();
        });

        it('unsubscribe removes only the targeted listener, not siblings', function () {
            $provider = new ListenerProvider();
            $survivor = fn() => null;
            $off = $provider->addListener(TestEvent::class, fn() => null);
            $provider->addListener(TestEvent::class, $survivor);

            $off();

            $remaining = iterator_to_array($provider->getListenersForEvent(new TestEvent()), preserve_keys: false);
            expect($remaining)->toBe([$survivor]);
        });
    });

    describe('removeListener', function () {
        it('returns true and removes the listener when it was registered', function () {
            $provider = new ListenerProvider();
            $listener = fn() => null;
            $provider->addListener(TestEvent::class, $listener);

            $removed = $provider->removeListener(TestEvent::class, $listener);

            expect($removed)->toBeTrue()
                ->and($provider->contains(TestEvent::class, $listener))->toBeFalse();
        });

        it('returns false when the listener is not registered', function () {
            $provider = new ListenerProvider();

            expect($provider->removeListener(TestEvent::class, fn() => null))->toBeFalse();
        });

        it('returns false when the event type has no listeners at all', function () {
            $provider = new ListenerProvider();
            $provider->addListener(AnotherEvent::class, fn() => null);

            expect($provider->removeListener(TestEvent::class, fn() => null))->toBeFalse();
        });

        it('removes only the first matching listener when the same callable is registered twice', function () {
            $provider = new ListenerProvider();
            $listener = fn() => null;
            $provider->addListener(TestEvent::class, $listener);
            $provider->addListener(TestEvent::class, $listener);

            $provider->removeListener(TestEvent::class, $listener);

            $remaining = iterator_to_array($provider->getListenersForEvent(new TestEvent()), preserve_keys: false);
            expect($remaining)->toBe([$listener]);
        });
    });

    describe('has', function () {
        it('returns false before any listener is registered', function () {
            expect((new ListenerProvider())->has(TestEvent::class))->toBeFalse();
        });

        it('returns true after a listener is registered', function () {
            $provider = new ListenerProvider();
            $provider->addListener(TestEvent::class, fn() => null);

            expect($provider->has(TestEvent::class))->toBeTrue();
        });

        it('returns false after all listeners for the event are removed', function () {
            $provider = new ListenerProvider();
            $listener = fn() => null;
            $provider->addListener(TestEvent::class, $listener);
            $provider->removeListener(TestEvent::class, $listener);

            expect($provider->has(TestEvent::class))->toBeFalse();
        });
    });

    describe('contains', function () {
        it('returns true for a registered listener', function () {
            $provider = new ListenerProvider();
            $listener = fn() => null;
            $provider->addListener(TestEvent::class, $listener);

            expect($provider->contains(TestEvent::class, $listener))->toBeTrue();
        });

        it('returns false for an unregistered listener', function () {
            $provider = new ListenerProvider();
            $provider->addListener(TestEvent::class, fn() => null);

            expect($provider->contains(TestEvent::class, fn() => null))->toBeFalse();
        });

        it('returns false for an unknown event type', function () {
            $provider = new ListenerProvider();

            expect($provider->contains(TestEvent::class, fn() => null))->toBeFalse();
        });
    });

    describe('addListeners / constructor', function () {
        it('bulk-registers a list of callables under a single event', function () {
            $order = [];
            $a = function () use (&$order) { $order[] = 'A'; };
            $b = function () use (&$order) { $order[] = 'B'; };

            $provider = new ListenerProvider([TestEvent::class => [$a, $b]]);

            foreach ($provider->getListenersForEvent(new TestEvent()) as $l) { $l(new TestEvent()); }

            expect($order)->toBe(['A', 'B']);
        });

        it('accepts a single callable as the group value', function () {
            $called = false;
            $provider = new ListenerProvider([
                TestEvent::class => function () use (&$called) { $called = true; },
            ]);

            foreach ($provider->getListenersForEvent(new TestEvent()) as $l) { $l(new TestEvent()); }

            expect($called)->toBeTrue();
        });

        it('accepts groups for multiple event types', function () {
            $log = [];
            $provider = new ListenerProvider([
                TestEvent::class => function () use (&$log) { $log[] = 'test'; },
                AnotherEvent::class => function () use (&$log) { $log[] = 'other'; },
            ]);

            foreach ($provider->getListenersForEvent(new TestEvent()) as $l) { $l(new TestEvent()); }
            foreach ($provider->getListenersForEvent(new AnotherEvent()) as $l) { $l(new AnotherEvent()); }

            expect($log)->toBe(['test', 'other']);
        });

        it('tolerates an empty group', function () {
            $provider = new ListenerProvider([TestEvent::class => []]);

            expect($provider->has(TestEvent::class))->toBeFalse();
        });

        it('addListeners returns the provider for fluent chaining', function () {
            $provider = new ListenerProvider();

            expect($provider->addListeners([]))->toBe($provider);
        });
    });
});
