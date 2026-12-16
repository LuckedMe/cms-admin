<?php

declare(strict_types=1);

namespace App\Entity\Faq;

use App\Repository\Faq\FaqTranslationRepository;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Translatable\Entity\MappedSuperclass\AbstractPersonalTranslation;

/**
 * Stores translatable fields of Faq for all locales except the default one.
 */
#[ORM\Table(name: 'faq_translations')]
#[ORM\UniqueConstraint(name: 'uniq_locale_object_field', columns: ['locale', 'object_id', 'field'])]
#[ORM\Entity(repositoryClass: FaqTranslationRepository::class)]
class FaqTranslation extends AbstractPersonalTranslation
{
    #[ORM\ManyToOne(targetEntity: Faq::class, inversedBy: 'translations')]
    #[ORM\JoinColumn(name: 'object_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    protected $object;

    public function __construct(?string $locale = null, ?string $field = null, ?string $value = null)
    {
        if ($locale !== null) {
            $this->setLocale($locale);
        }

        if ($field !== null) {
            $this->setField($field);
        }

        if ($value !== null) {
            $this->setContent($value);
        }
    }
}
