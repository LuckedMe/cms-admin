<?php

declare(strict_types=1);

namespace App\Message\Query\Site;

use App\MessageHandler\Query\Site\GetSiteFaqDetailsHandler;
use App\Security\User\ApiSiteUser;
use Symfony\Component\Uid\Uuid;

/**
 * @see GetSiteFaqDetailsHandler
 */
readonly class GetSiteFaqDetailsQuery
{
    public function __construct(
        public ApiSiteUser $user,
        public Uuid $faqId,
    ) {
    }
}
