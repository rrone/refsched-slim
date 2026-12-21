<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Maps the page keys used by the view classes ('greetPath', 'fullPath', ...) to routes.
 */
class UrlMap
{
    public const ROUTES = [
        'logonPath' => 'logon',
        'logonUsersPath' => 'logonUsers',
        'editrefPath' => 'editref',
        'endPath' => 'end',
        'fullPath' => 'full',
        'greetPath' => 'greet',
        'lockPath' => 'lock',
        'unlockPath' => 'unlock',
        'refsPath' => 'refs',
        'masterPath' => 'master',
        'schedPath' => 'sched',
        'fullXlsPath' => 'fullexport',
        'adminPath' => 'admin',
        'schedTemplatePath' => 'sched_template',
        'schedImportPath' => 'sched_import',
        'logExportPath' => 'log_export',
        'naPath' => 'na',
        'editGamePath' => 'edit_game',
        'editEventsPath' => 'edit_events',
        'fieldmap' => 'fieldmap',
        'hideMRPath' => 'hidemr',
        'showMRPath' => 'showmr',
        'hideMRDivPath' => 'hidemrd',
        'showMRDivPath' => 'showmrd',
        'infoPath' => 'info',
    ];

    public function __construct(private readonly UrlGeneratorInterface $router)
    {
    }

    public function path(string $key): string
    {
        return $this->router->generate(self::ROUTES[$key] ?? $key);
    }
}
