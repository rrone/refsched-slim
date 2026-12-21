<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\SchedulerRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Looks up the Section/Area/Region of a portal name (used by other AYSO tools; no login).
 */
class SarController extends AbstractController
{
    public function __construct(private readonly SchedulerRepository $sr)
    {
    }

    #[Route('/sar', name: 'sar', methods: ['GET'], defaults: ['portal' => null])]
    #[Route('/sar/{portal}', name: 'portal', methods: ['GET'], requirements: ['portal' => '.+'])]
    public function index(?string $portal = null): Response
    {
        return new Response($this->retrieveSAR($portal));
    }

    private function retrieveSAR(?string $portalName): string
    {
        $sarRec = $this->sr->getSARRec($portalName);

        if (empty($sarRec)) {
            return 'SAR not found';
        }

        // Same rules as the Slim version: a record with no area yields an empty string.
        if (!empty($sarRec->region)) {
            return $sarRec->section.'/'.$sarRec->area.'/'.$sarRec->region;
        }

        if (!empty($sarRec->area)) {
            return $sarRec->section.'/'.$sarRec->area;
        }

        return '';
    }
}
