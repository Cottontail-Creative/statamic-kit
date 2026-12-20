<?php

namespace Cottontail\StatamicKit\Support;

use Dom\HTMLDocument;
use Symfony\Component\HttpFoundation\Response;

class PreviewProtection
{
    public function apply(Response $response): void
    {
        if (config('cottontail-kit.site_env') === 'production' || $response->isRedirection()) {
            return;
        }

        $mediaType = strtolower(trim(explode(';', $response->headers->get('Content-Type', ''))[0]));
        $html = $response->getContent();

        if ($mediaType !== 'text/html' || ! is_string($html) || $html === '') {
            return;
        }

        // HTML5 parsing finds the real head, including omitted head tags, without
        // mistaking comments or JavaScript strings for an existing robots tag.
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
        $head = $document->getElementsByTagName('head')->item(0);

        foreach ($head->getElementsByTagName('meta') as $meta) {
            if (strtolower($meta->getAttribute('name')) !== 'robots') {
                continue;
            }

            $directives = preg_split('/[\s,]+/', strtolower($meta->getAttribute('content')));

            if (in_array('noindex', $directives, true) && in_array('nofollow', $directives, true)) {
                return;
            }
        }

        $meta = $document->createElement('meta');
        $meta->setAttribute('name', 'robots');
        $meta->setAttribute('content', 'noindex, nofollow');
        $head->insertBefore($meta, $head->firstChild);

        $response->setContent($document->saveHtml());
        $response->headers->remove('Content-Length');
        $response->headers->remove('ETag');
    }
}
