<?php

declare(strict_types=1);

use Componenta\Event\Provider\CompositeProvider;
use Componenta\Event\Provider\ListenerProvider;
use Componenta\Event\Provider\PrioritizedProvider;
use Componenta\Event\Tests\Fixture\AnotherEvent;
use Componenta\Event\Tests\Fixture\TestEvent;
use Psr\EventDispatcher\ListenerProviderInterface;

describe('CompositeProvider', function () {
    describe('getListenersForEvent', function () {
        it('yields listeners from every child provider in the order they were added', function () {
            $a = new ListenerProvider();
            $b = new ListenerProvider();
            $listenerA = fn() => null;
            $listenerB1 = fn() => null;
            $listenerB2 = fn() => null;
            $a->addListener(TestEvent::class, $listenerA);
            $b->addListener(TestEvent::class, $listenerB1);
            $b->addListener(TestEvent::class, $listenerB2);

            $composite = new CompositeProvider([$a, $b]);

            $yielded = iterator_to_array($composite->getListenersForEvent(new TestEvent()), preserve_keys: false);
            expect($yielded)->toBe([$listenerA, $listenerB1, $listenerB2]);
        });

        it('yields nothing when no child has listeners for the event', function () {
            $composite = new CompositeProvider([new ListenerProvider(), new ListenerProvider()]);

            $yielded = iterator_to_array($composite->getListenersForEvent(new TestEvent()), preserve_keys: false);
            expect($yielded)->toBe([]);
        });

        it('works with children that are plain PSR-14 providers (not event-type-aware)', function () {
            $externalProvider = new class implements ListenerProviderInterface {
                public function getListenersForEvent(object $event): iterable
                {
                    yield fn() => null;
                }
            };

            $composite = new CompositeProvider([$externalProvider]);
            $yielded = iterator_to_array($composite->getListenersForEvent(new TestEvent()), preserve_keys: false);

            expect($yielded)->toHaveCount(1);
        });
    });

    describe('add', function () {
        it('appends a provider and returns self for fluent chaining', function () {
            $composite = new CompositeProvider();
            $child = new ListenerProvider();

            expect($composite->add($child))->toBe($composite)
                ->and($composite->contains($child))->toBeTrue();
        });

        it('rejects a provider cycle at registration without mutating the provider list', function (bool $direct) {
            $target = new CompositeProvider();
            $provider = $direct ? $target : new CompositeProvider([new CompositeProvider([$target])]);
            $rejected = false;
            try {
                $target->add($provider);
            } catch (\InvalidArgumentException) {
                $rejected = true;
            }

            expect($rejected)->toBeTrue()
                ->and($target->providers)->toBe([]);
        })->with(['direct' => true, 'transitive' => false]);
    });

    describe('contains', function () {
        it('returns true for a directly added child', function () {
            $child = new ListenerProvider();
            $composite = new CompositeProvider([$child]);

            expect($composite->contains($child))->toBeTrue();
        });

        it('returns true for a child nested inside another CompositeProvider', function () {
            $deep = new ListenerProvider();
            $middle = new CompositeProvider([$deep]);
            $outer = new CompositeProvider([$middle]);

            expect($outer->contains($deep))->toBeTrue();
        });

        it('returns false for a provider that is not part of the composite', function () {
            $composite = new CompositeProvider([new ListenerProvider()]);

            expect($composite->contains(new ListenerProvider()))->toBeFalse();
        });

        it('is recursive across multiple nesting levels', function () {
            $target = new ListenerProvider();
            $level3 = new CompositeProvider([$target]);
            $level2 = new CompositeProvider([$level3]);
            $level1 = new CompositeProvider([$level2]);

            expect($level1->contains($target))->toBeTrue();
        });
    });

    describe('has', function () {
        it('returns true when an event-type-aware child reports listeners', function () {
            $filled = new ListenerProvider();
            $filled->addListener(TestEvent::class, fn() => null);
            $composite = new CompositeProvider([new ListenerProvider(), $filled]);

            expect($composite->has(TestEvent::class))->toBeTrue();
        });

        it('returns false when no event-type-aware child reports listeners', function () {
            $composite = new CompositeProvider([new ListenerProvider(), new ListenerProvider()]);

            expect($composite->has(TestEvent::class))->toBeFalse();
        });

        it('returns false for events that no aware child is registered for', function () {
            $provider = new ListenerProvider();
            $provider->addListener(TestEvent::class, fn() => null);
            $composite = new CompositeProvider([$provider]);

            expect($composite->has(AnotherEvent::class))->toBeFalse();
        });

        it('propagates through nested composites', function () {
            $filled = new ListenerProvider();
            $filled->addListener(TestEvent::class, fn() => null);
            $nested = new CompositeProvider([new CompositeProvider([$filled])]);

            expect($nested->has(TestEvent::class))->toBeTrue();
        });

        it('aggregates across different aware provider types (ListenerProvider + PrioritizedProvider)', function () {
            $prio = new PrioritizedProvider();
            $prio->addListener(TestEvent::class, fn() => null, 5);
            $composite = new CompositeProvider([new ListenerProvider(), $prio]);

            expect($composite->has(TestEvent::class))->toBeTrue();
        });

        it('ignores children that are not event-type-aware', function () {
            $opaque = new class implements ListenerProviderInterface {
                public function getListenersForEvent(object $event): iterable { return []; }
            };
            $composite = new CompositeProvider([$opaque]);

            expect($composite->has(TestEvent::class))->toBeFalse();
        });
    });
});
