<?php

declare(strict_types=1);

namespace App\Service\CmsEmbed;

class AuthResetPasswordForm extends AbstractCmsEmbed
{

    public const string ID    = 'auth-reset-password-form';
    public const string LABEL = 'Auth Reset Password Form';
    public const string HELP  = 'Auth Reset Password Form Embed Content';
    public const bool ACTIVE  = true;

    public function render(array $params = []): ?string
    {
        return $this->twig->render($this->resolveRenderTemplate(), $params);
    }
}
