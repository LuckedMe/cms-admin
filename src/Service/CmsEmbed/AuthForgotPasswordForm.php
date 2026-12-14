<?php

declare(strict_types=1);

namespace App\Service\CmsEmbed;

class AuthForgotPasswordForm extends AbstractCmsEmbed
{

    public const string ID    = 'auth-forgot-password-form';
    public const string LABEL = 'Auth Forgot Password Form';
    public const string HELP  = 'Auth Forgot Password Form Embed Content';
    public const bool ACTIVE  = true;

    public function render(array $params = []): ?string
    {
        return $this->twig->render($this->resolveRenderTemplate(), $params);
    }
}
