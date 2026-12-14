<?php

declare(strict_types=1);

namespace App\Service\CmsEmbed;

class AuthProfileForm extends AbstractCmsEmbed
{
    public const string ID    = 'auth-profile-form';
    public const string LABEL = 'Auth Profile Form';
    public const string HELP  = 'Auth Profile Form  Embed Content';
    public const bool ACTIVE  = true;

    public function render(array $params = []): ?string
    {
        return $this->twig->render($this->resolveRenderTemplate(), $params);
    }
}
