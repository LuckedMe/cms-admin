<?php

declare(strict_types=1);

namespace App\Entity\Faq;

use App\Entity\AbstractEntity;
use App\Entity\Traits\ActiveEntityTrait;
use App\Entity\Traits\ContentEntityTrait;
use App\Entity\Traits\PositionEntityTrait;
use App\Entity\Traits\TitleEntityTrait;
use App\Repository\Faq\FaqItemRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Mapping\Annotation as Gedmo;
use Gedmo\Translatable\Translatable;

#[ORM\Table(name: 'faq_items')]
#[ORM\Index(name: 'idx_active', columns: ['active'])]
#[ORM\Index(name: 'idx_position', columns: ['position'])]
#[ORM\Index(name: 'fk_faq_id', columns: ['faq_id'])]
#[ORM\Entity(repositoryClass: FaqItemRepository::class)]
#[Gedmo\TranslationEntity(class: FaqItemTranslation::class)]
class FaqItem extends AbstractEntity implements Translatable
{
    use ActiveEntityTrait;
    use PositionEntityTrait;
    use TitleEntityTrait;
    use ContentEntityTrait;

    #[ORM\ManyToOne(targetEntity: Faq::class, inversedBy: 'items')]
    #[ORM\JoinColumn(name: 'faq_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    private ?Faq $faq = null;

    /**
     * Not mapped: holds the locale the translatable fields are loaded/saved in.
     * Protected, not private: Gedmo resolves it via the subclass (Page, Article) reflection.
     */
    #[Gedmo\Locale]
    protected ?string $locale = null;

    /**
     * @var Collection<int, FaqItemTranslation>
     */
    #[ORM\OneToMany(targetEntity: FaqItemTranslation::class, mappedBy: 'object', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $translations;

    /**
     * Translatable fields: redeclared from the traits above to add #[Gedmo\Translatable].
     * The attribute can't go on the traits themselves, they're shared with non-translatable entities.
     */
    #[Gedmo\Translatable]
    #[ORM\Column(name: 'title', type: Types::STRING, length: 255, nullable: true)]
    private ?string $title = null;

    #[Gedmo\Translatable]
    #[ORM\Column(name: 'content', type: Types::TEXT, length: 65535, nullable: true)]
    private ?string $content = null;

    public function __construct()
    {
        $this->translations = new ArrayCollection();
    }

    public function getFaq(): ?Faq
    {
        return $this->faq;
    }

    public function setFaq(?Faq $faq): static
    {
        $this->faq = $faq;

        return $this;
    }

    public function getLocale(): ?string
    {
        return $this->locale;
    }

    public function setLocale(?string $locale): static
    {
        $this->locale = $locale;

        return $this;
    }

    /**
     * @return Collection<int, FaqItemTranslation>
     */
    public function getTranslations(): Collection
    {
        return $this->translations;
    }

    public function addTranslation(FaqItemTranslation $translation): static
    {
        if (!$this->translations->contains($translation)) {
            $this->translations->add($translation);
            $translation->setObject($this);
        }

        return $this;
    }

    public function removeTranslation(FaqItemTranslation $translation): static
    {
        if ($this->translations->removeElement($translation)) {
            // set the owning side to null (unless already changed)
            if ($translation->getObject() === $this) {
                $translation->setObject(null);
            }
        }

        return $this;
    }
}
