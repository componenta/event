<?php

declare(strict_types=1);

use Componenta\Event\Provider\PrioritizedProvider;
use Componenta\Event\Provider\SortMode;
use Componenta\Event\Tests\Fixture\PrioritizedInvokable;
use Componenta\Event\Tests\Fixture\AnotherEvent;
use Componenta\Event\Tests\Fixture\TestEvent;

/**
 * @param-out array<int, string> $log
 */
function tag(string $label, array &$log): Closure
{
    return function () use ($label, &$log) { $log[] = $label; };
}

describe('PrioritizedProvider', function () {
    describe('priority ordering', function () {
        it('yields listeners in descending priority by default', function () {
            $log = [];
            $provider = new PrioritizedProvider();
            $provider->addListener(TestEvent::class, tag('low', $log), 1);
            $provider->addListener(TestEvent::class, tag('high', $log), 10);
            $provider->addListener(TestEvent::class, tag('mid', $log), 5);

            foreach ($provider->getListenersForEvent(new TestEvent()) as $l) { $l(new TestEvent()); }

            expect($log)->toBe(['high', 'mid', 'low']);
        });

        it('yields listeners in ascending priority when SortMode::ASC is set', function () {
            $log = [];
            $provider = new PrioritizedProvider([], SortMode::ASC);
            $provider->addListener(TestEvent::class, tag('low', $log), 1);
            $provider->addListener(TestEvent::class, tag('high', $log), 10);
            $provider->addListener(TestEvent::class, tag('mid', $log), 5);

            foreach ($provider->getListenersForEvent(new TestEvent()) as $l) { $l(new TestEvent()); }

            expect($log)->toBe(['low', 'mid', 'high']);
        });

        it('preserves registration order among listeners with equal priority', function () {
            $log = [];
            $provider = new PrioritizedProvider();
            $provider->addListener(TestEvent::class, tag('first', $log), 5);
            $provider->addListener(TestEvent::class, tag('second', $log), 5);
            $provider->addListener(TestEvent::class, tag('third', $log), 5);

            foreach ($provider->getListenersForEvent(new TestEvent()) as $l) { $l(new TestEvent()); }

            expect($log)->toBe(['first', 'second', 'third']);
        });

        it('places a listener added after the first dispatch in its correct sorted position', function () {
            $log = [];
            $provider = new PrioritizedProvider();
            $provider->addListener(TestEvent::class, tag('low', $log), 1);

            foreach ($provider->getListenersForEvent(new TestEvent()) as $l) { $l(new TestEvent()); }
            $log = [];

            $provider->addListener(TestEvent::class, tag('high', $log), 100);

            foreach ($provider->getListenersForEvent(new TestEvent()) as $l) { $l(new TestEvent()); }

            expect($log)->toBe(['high', 'low']);
        });

        it('reorders correctly after a listener is unsubscribed', function () {
            $log = [];
            $provider = new PrioritizedProvider();
            $provider->addListener(TestEvent::class, tag('lo', $log), 1);
            $offHi = $provider->addListener(TestEvent::class, tag('hi', $log), 100);
            $provider->addListener(TestEvent::class, tag('mid', $log), 50);

            foreach ($provider->getListenersForEvent(new TestEvent()) as $l) { $l(new TestEvent()); }
            expect($log)->toBe(['hi', 'mid', 'lo']);

            $log = [];
            $offHi();
            foreach ($provider->getListenersForEvent(new TestEvent()) as $l) { $l(new TestEvent()); }

            expect($log)->toBe(['mid', 'lo']);
        });
    });

    describe('priority resolution', function () {
        it('reads priority from PrioritizedListenerInterface when none is explicitly provided', function () {
            $log = [];
            $provider = new PrioritizedProvider();
            $provider->addListener(TestEvent::class, tag('plain', $log)); // priority 0
            $provider->addListener(TestEvent::class, new PrioritizedInvokable(50, function () use (&$log) { $log[] = 'iface'; }));

            foreach ($provider->getListenersForEvent(new TestEvent()) as $l) { $l(new TestEvent()); }

            expect($log)->toBe(['iface', 'plain']);
        });

        it('defaults to priority 0 for plain callables without an explicit priority', function () {
            $log = [];
            $provider = new PrioritizedProvider();
            $provider->addListener(TestEvent::class, tag('withDefault', $log));
            $provider->addListener(TestEvent::class, tag('withExplicit', $log), 0);

            foreach ($provider->getListenersForEvent(new TestEvent()) as $l) { $l(new TestEvent()); }

            // Equal priority -> registration order
            expect($log)->toBe(['withDefault', 'withExplicit']);
        });

        it('honors an explicit priority even when the listener implements PrioritizedListenerInterface', function () {
            $log = [];
            $provider = new PrioritizedProvider();
            $provider->addListener(TestEvent::class, tag('normal', $log), 10);
            $provider->addListener(
                TestEvent::class,
                new PrioritizedInvokable(999, function () use (&$log) { $log[] = 'override'; }),
                priority: 0, // explicit beats interface
            );

            foreach ($provider->getListenersForEvent(new TestEvent()) as $l) { $l(new TestEvent()); }

            expect($log)->toBe(['normal', 'override']);
        });
    });

    describe('addListener / unsubscribe', function () {
        it('returns an unsubscribe closure that removes the listener', function () {
            $provider = new PrioritizedProvider();
            $off = $provider->addListener(TestEvent::class, fn() => null, 5);

            $off();

            expect($provider->has(TestEvent::class))->toBeFalse();
        });

        it('unsubscribe closure is idempotent', function () {
            $provider = new PrioritizedProvider();
            $off = $provider->addListener(TestEvent::class, fn() => null, 5);

            $off();
            $off(); // must not throw

            expect($provider->has(TestEvent::class))->toBeFalse();
        });
    });

    describe('removeListener / contains / has', function () {
        it('removes the first matching registration in the current provider order', function (SortMode $mode, bool $sortFirst) {
            $provider = new PrioritizedProvider(mode: $mode);
            $duplicate = static fn () => null;
            $marker = static fn () => null;
            $lastPriority = $mode === SortMode::DESC ? -10 : 10;
            $offFirst = $provider->addListener(TestEvent::class, $duplicate, $lastPriority);
            $provider->addListener(TestEvent::class, $marker, 0);
            $offLast = $provider->addListener(TestEvent::class, $duplicate, -$lastPriority);

            if ($sortFirst) {
                iterator_to_array($provider->getListenersForEvent(new AnotherEvent()));
            }

            expect($provider->removeListener(TestEvent::class, $duplicate))->toBeTrue()
                ->and(iterator_to_array($provider->getListenersForEvent(new TestEvent())))
                ->toBe($sortFirst ? [$marker, $duplicate] : [$duplicate, $marker]);

            $removedToken = $sortFirst ? $offLast : $offFirst;
            $remainingToken = $sortFirst ? $offFirst : $offLast;
            $removedToken();
            expect($provider->contains(TestEvent::class, $duplicate))->toBeTrue();
            $remainingToken();
            expect(iterator_to_array($provider->getListenersForEvent(new TestEvent())))->toBe([$marker]);
        })->with([
            'descending before sorting' => [SortMode::DESC, false],
            'descending after another event sorted the provider' => [SortMode::DESC, true],
            'ascending before sorting' => [SortMode::ASC, false],
            'ascending after another event sorted the provider' => [SortMode::ASC, true],
        ]);

        it('removeListener returns true and removes a registered listener', function () {
            $provider = new PrioritizedProvider();
            $listener = fn() => null;
            $provider->addListener(TestEvent::class, $listener, 3);

            expect($provider->removeListener(TestEvent::class, $listener))->toBeTrue()
                ->and($provider->contains(TestEvent::class, $listener))->toBeFalse();
        });

        it('removeListener returns false when the listener is not registered', function () {
            $provider = new PrioritizedProvider();

            expect($provider->removeListener(TestEvent::class, fn() => null))->toBeFalse();
        });

        it('contains returns true for a registered listener regardless of priority', function () {
            $provider = new PrioritizedProvider();
            $listener = fn() => null;
            $provider->addListener(TestEvent::class, $listener, 42);

            expect($provider->contains(TestEvent::class, $listener))->toBeTrue();
        });

        it('has is false for an empty provider and true after a listener is registered', function () {
            $provider = new PrioritizedProvider();
            expect($provider->has(TestEvent::class))->toBeFalse();

            $provider->addListener(TestEvent::class, fn() => null);
            expect($provider->has(TestEvent::class))->toBeTrue();
        });
    });

    describe('addListeners', function () {
        it('accepts [callable, int] pairs with explicit priorities', function () {
            $log = [];
            $provider = new PrioritizedProvider();

            $provider->addListeners([
                TestEvent::class => [
                    [tag('P5', $log), 5],
                    [tag('P0', $log), 0],
                    [tag('P10', $log), 10],
                ],
            ]);

            foreach ($provider->getListenersForEvent(new TestEvent()) as $l) { $l(new TestEvent()); }

            expect($log)->toBe(['P10', 'P5', 'P0']);
        });

        it('accepts a mix of callables and [callable, int] pairs in one group', function () {
            $log = [];
            $provider = new PrioritizedProvider();

            $provider->addListeners([
                TestEvent::class => [
                    tag('plain', $log),          // priority 0
                    [tag('high', $log), 100],    // explicit
                    new PrioritizedInvokable(50, function () use (&$log) { $log[] = 'iface'; }),
                ],
            ]);

            foreach ($provider->getListenersForEvent(new TestEvent()) as $l) { $l(new TestEvent()); }

            expect($log)->toBe(['high', 'iface', 'plain']);
        });

        it('treats a single [callable, int] pair as the group (not as a list of callables)', function () {
            $log = [];
            $provider = new PrioritizedProvider();

            $provider->addListeners([
                TestEvent::class => [tag('only', $log), 7],
            ]);

            foreach ($provider->getListenersForEvent(new TestEvent()) as $l) { $l(new TestEvent()); }

            expect($log)->toBe(['only']);
        });

        it('accepts a bare callable as the group value', function () {
            $called = false;
            $provider = new PrioritizedProvider([
                TestEvent::class => function () use (&$called) { $called = true; },
            ]);

            foreach ($provider->getListenersForEvent(new TestEvent()) as $l) { $l(new TestEvent()); }

            expect($called)->toBeTrue();
        });

        it('throws InvalidArgumentException when a group value is not a callable, pair, or iterable', function () {
            expect(fn() => (new PrioritizedProvider())->addListeners([TestEvent::class => 123]))
                ->toThrow(InvalidArgumentException::class);
        });

        it('retains the valid registrations before a bulk failure', function (SortMode $mode, array $expected, bool $invalidGroup) {
            $log = [];
            $event = new TestEvent();
            $provider = new PrioritizedProvider([], $mode);
            $provider->addListener(TestEvent::class, tag('existing', $log), 2);
            foreach ($provider->getListenersForEvent($event) as $listener) {
                $listener($event);
            }
            expect($log)->toBe(['existing']);
            $log = [];

            $valid = [tag('retained', $log), 7];
            $entries = $invalidGroup
                ? [TestEvent::class => [$valid], AnotherEvent::class => 123]
                : [TestEvent::class => [$valid, 'not-a-callable', tag('unreached', $log)]];
            expect(fn () => $provider->addListeners($entries))->toThrow(InvalidArgumentException::class);

            foreach ($provider->getListenersForEvent($event) as $listener) {
                $listener($event);
            }
            expect($log)->toBe($expected);
        })->with([
            'ascending' => [SortMode::ASC, ['existing', 'retained']],
            'descending' => [SortMode::DESC, ['retained', 'existing']],
        ])->with(['bad entry' => [false], 'bad group' => [true]]);

        it('returns the provider for fluent chaining', function () {
            $provider = new PrioritizedProvider();

            expect($provider->addListeners([]))->toBe($provider);
        });
    });

    describe('mode', function () {
        it('is readonly after construction', function () {
            $provider = new PrioritizedProvider();

            expect(fn() => $provider->mode = SortMode::ASC)->toThrow(Error::class);
        });
    });
});
