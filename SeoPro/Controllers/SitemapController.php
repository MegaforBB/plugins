<?php

declare(strict_types=1);

namespace Plugins\SeoPro\Controllers;

use App\Controllers\BaseController;
use Plugins\SeoPro\Services\SitemapService;

/** /sitemap-{parça}.xml ve .xml.gz */
class SitemapController extends BaseController
{
    public function part(string $part): string
    {
        return $this->serve($part, false);
    }

    public function partGz(string $part): string
    {
        return $this->serve($part, true);
    }

    private function serve(string $part, bool $gz): string
    {
        $xml = SitemapService::get($part);
        if ($xml === null) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');

            return 'Not found';
        }
        header('X-Robots-Tag: noindex');
        if ($gz) {
            header('Content-Type: application/gzip');
            header('Content-Disposition: inline; filename="sitemap-' . $part . '.xml.gz"');

            return (string) gzencode($xml, 6);
        }
        header('Content-Type: application/xml; charset=utf-8');

        return $xml;
    }
}
