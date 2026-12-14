<?php

declare(strict_types=1);

namespace App\Service\CmsEmbed;

class AuthLoginFormCmsEmbed extends AbstractCmsEmbed
{
    public const string ID    = 'auth-login-form';
    public const string LABEL = 'Auth Login Form';
    public const string HELP  = 'Auth Login Form  Embed Content';
    public const bool ACTIVE  = true;

    public function render(array $params = []): ?string
    {
        return $this->twig->render($this->resolveRenderTemplate(), $params);
    }
}
