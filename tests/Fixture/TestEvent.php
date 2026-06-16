<?php

declare(strict_types=1);

namespace Componenta\Event\Tests\Fixture;

final class TestEvent
{
    public function __construct(public string $tag = '') {}
}
