<?php

declare(strict_types=1);

namespace App\Admin\Site\Faq;

use App\Admin\Faq\FaqItemAdmin as BaseFaqItemAdmin;
use App\Entity\Faq\FaqItem;

/**
 * @method FaqItem|null getSubject()
 */
class FaqItemInlineAdmin extends BaseFaqItemAdmin
{
}
