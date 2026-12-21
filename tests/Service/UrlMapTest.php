<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\UrlMap;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class UrlMapTest extends TestCase
{
    public function testMapsKnownKeysToRouteNames(): void
    {
        $router = $this->createMock(UrlGeneratorInterface::class);
        $router->expects(self::once())
            ->method('generate')
            ->with('greet')
            ->willReturn('/greet');

        $urls = new UrlMap($router);

        self::assertSame('/greet', $urls->path('greetPath'));
    }

    public function testFallsBackToKeyWhenUnknown(): void
    {
        $router = $this->createMock(UrlGeneratorInterface::class);
        $router->expects(self::once())
            ->method('generate')
            ->with('custom_route')
            ->willReturn('/custom');

        $urls = new UrlMap($router);

        self::assertSame('/custom', $urls->path('custom_route'));
    }

    public function testAllConfiguredRoutesAreNonEmptyStrings(): void
    {
        self::assertNotEmpty(UrlMap::ROUTES);
        foreach (UrlMap::ROUTES as $key => $route) {
            self::assertNotSame('', $key);
            self::assertNotSame('', $route);
        }
    }
}
