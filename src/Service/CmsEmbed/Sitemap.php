<?php

declare(strict_types=1);

namespace App\Service\CmsEmbed;

class Sitemap extends AbstractCmsEmbed
{
    public const string ID    = 'sitemap';
    public const string LABEL = 'Sitemap';
    public const string HELP  = 'Sitemap Embed Content';
    public const bool ACTIVE  = true;

    public function render(array $params = []): ?string
    {
        return $this->twig->render($this->resolveRenderTemplate(), $params);
    }
}
