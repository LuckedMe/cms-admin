<?php

declare(strict_types=1);

namespace App\Message\Query\Site;

use App\MessageHandler\Query\Site\GetSiteFaqDetailsHandler;
use App\Security\User\ApiSiteUser;

/**
 * @see GetSiteFaqDetailsHandler
 */
readonly class GetSiteFaqDetailsQuery
{
    public function __construct(
        public ApiSiteUser $user,
        public string $faqSlug,
    ) {
    }
}
