<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Twig\AppExtension;
use PHPUnit\Framework\TestCase;

final class AppExtensionTest extends TestCase
{
    public function testRegistersVersionFunction(): void
    {
        $extension = new AppExtension('2026.12.21.10');
        $functions = $extension->getFunctions();

        self::assertCount(1, $functions);
        self::assertSame('version', $functions[0]->getName());

        $callable = $functions[0]->getCallable();
        self::assertIsCallable($callable);
        self::assertSame('Version 2026.12.21.10', $callable());
    }
}
