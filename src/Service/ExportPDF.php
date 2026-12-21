<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\HttpFoundation\Response;

/**
 * Streams the event's PDF field map.
 */
class ExportPDF
{
    public function handler(string $fieldMap): ?Response
    {
        if ('' === $fieldMap) {
            return null;
        }

        $content = @file_get_contents($fieldMap);
        if (false === $content) {
            return null;
        }

        $name = basename((string) parse_url($fieldMap, PHP_URL_PATH)) ?: 'field_map.pdf';

        $response = new Response($content);
        $response->headers->set('Content-Type', 'application/pdf');
        $response->headers->set('Content-Disposition', "inline; filename=$name");

        return $response;
    }
}
