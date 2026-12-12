<?php

declare(strict_types=1);

namespace App\Service\CmsEmbed;

use App\Contract\CmsEmbed\CmsEmbedInterface;

class ContactUsFormCmsEmbed extends AbstractCmsEmbed
{
    public const string ID    = 'contact-us-form';
    public const string LABEL = 'Contact Us Form';
    public const string HELP  = 'Contact Us Form Embed Content';
    public const bool ACTIVE  = true;

    public function render(array $params = []): ?string
    {
        return $this->twig->render($this->resolveRenderTemplate(), $params);
    }
}
