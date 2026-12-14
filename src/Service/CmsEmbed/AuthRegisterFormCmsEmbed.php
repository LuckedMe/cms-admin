<?php

declare(strict_types=1);

namespace App\Service\CmsEmbed;

class AuthRegisterFormCmsEmbed extends AbstractCmsEmbed
{
    public const string ID    = 'auth-register-form';
    public const string LABEL = 'Auth Register Form';
    public const string HELP  = 'Auth Register Form  Embed Content';
    public const bool ACTIVE  = true;

    public function render(array $params = []): ?string
    {
        return $this->twig->render($this->resolveRenderTemplate(), $params);
    }
}
