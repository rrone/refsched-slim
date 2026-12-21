<?php

declare(strict_types=1);

namespace App\Twig;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class AppExtension extends AbstractExtension
{
    public function __construct(
        #[Autowire('%app.version%')]
        private readonly string $version,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('version', fn (): string => 'Version '.$this->version),
        ];
    }
}
