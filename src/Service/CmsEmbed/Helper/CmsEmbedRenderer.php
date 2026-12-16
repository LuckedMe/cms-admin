<?php

declare(strict_types=1);

namespace App\Service\CmsEmbed\Helper;

use DOMElement;
use DOMException;
use Symfony\Component\DomCrawler\Crawler;

use function html_entity_decode;
use function str_starts_with;
use function substr;

readonly class CmsEmbedRenderer
{
    public function __construct(
        private CmsEmbedCollection $cmsEmbedCollection,
    ) {
    }

    public function render(?string $content): ?string
    {
        if ($content === null) {
            return null;
        }

        $content = html_entity_decode($content);
        $crawler = new Crawler($content);

        $crawler->filter('[data-cms-embed-id]')->each(
            /**
             * @throws DOMException
             */
            function (Crawler $embedCrawler) {
                $node = $embedCrawler->getNode(0);

                if (!$node instanceof DOMElement) {
                    return;
                }

                $html       = '';
                $cmsEmbedId = $embedCrawler->attr('data-cms-embed-id');

                // Resolve target HTML to replace
                if ($cmsEmbedId !== null
                    && ($cmsEmbed = $this->cmsEmbedCollection->getOneById($cmsEmbedId)) !== null
                ) {
                    $parsedParams = [];

                    if ($node->hasAttributes()) {
                        foreach ($node->attributes as $attr) {
                            if (str_starts_with($attr->nodeName, 'data-')) {
                                $key                = substr($attr->nodeName, 5);
                                $parsedParams[$key] = $attr->nodeValue;
                            }
                        }
                    }

                    $html = $cmsEmbed->render(['params' => $parsedParams]) ?? '';
                }

                // Parse rendered $html safely and import its nodes into the main DOM
                $doc      = $node->ownerDocument;
                $fragment = $doc->createDocumentFragment();

                if ($html !== '') {
                    $tempCrawler = new Crawler($html);
                    $body        = $tempCrawler->filter('body')->getNode(0);

                    if ($body) {
                        foreach ($body->childNodes as $child) {
                            $fragment->appendChild($doc->importNode($child, true));
                        }
                    }
                }

                // Replace the placeholder element in-place (if $html is empty, it cleanly removes the placeholder)
                $node->replaceWith($fragment);
            });

        // Return the updated HTML (use $crawler->outerHtml() if $content is a full <html> document)
        return $crawler->filter('body')->count() > 0
            ? $crawler->filter('body')->html()
            : $crawler->html();
    }
}
