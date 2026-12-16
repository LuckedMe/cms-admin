<?php

declare(strict_types=1);

namespace App\Service\CmsEmbed;

class Banner extends AbstractCmsEmbed
{
    public const string ID    = 'banner';
    public const string LABEL = 'Banner';
    public const string HELP  = 'Banner Embed Content';
    public const bool ACTIVE  = false;
}
