<?php

declare(strict_types=1);

namespace App\Entity\Faq;

use App\Entity\AbstractEntity;
use App\Entity\Site\Site;
use App\Entity\Traits\ActiveEntityTrait;
use App\Entity\Traits\PositionEntityTrait;
use App\Entity\Traits\SystemKeyEntityTrait;
use App\Entity\Traits\TitleEntityTrait;
use App\Repository\Faq\FaqRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Mapping\Annotation as Gedmo;
use Gedmo\Translatable\Translatable;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;

#[ORM\Table(name: 'faqs')]
#[ORM\Index(name: 'idx_active', columns: ['active'])]
#[ORM\Index(name: 'idx_position', columns: ['position'])]
#[ORM\Index(name: 'fk_site_id', columns: ['site_id'])]
#[ORM\UniqueConstraint(name: 'uniq_site_system_key', columns: ['system_key', 'site_id'])]
#[ORM\Entity(repositoryClass: FaqRepository::class)]
#[Gedmo\TranslationEntity(class: FaqTranslation::class)]
#[UniqueEntity(fields: ['systemKey', 'site'], message: 'FAQ.SYSTEM_KEY_NOT_UNIQUE', errorPath: 'systemKey')]
class Faq extends AbstractEntity implements Translatable
{
    use SystemKeyEntityTrait;
    use ActiveEntityTrait;
    use PositionEntityTrait;
    use TitleEntityTrait;

    #[ORM\Column(name: 'show_title', type: Types::BOOLEAN, nullable: false, options: ['default' => true])]
    private bool $showTitle = true;

    #[ORM\ManyToOne(targetEntity: Site::class, inversedBy: 'faqs')]
    #[ORM\JoinColumn(name: 'site_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    private ?Site $site = null;

    /**
     * Not mapped: holds the locale the translatable fields are loaded/saved in.
     * Protected, not private: Gedmo resolves it via the subclass (Page, Article) reflection.
     */
    #[Gedmo\Locale]
    protected ?string $locale = null;

    /**
     * @var Collection<int, FaqTranslation>
     */
    #[ORM\OneToMany(targetEntity: FaqTranslation::class, mappedBy: 'object', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $translations;

    /**
     * Translatable fields: redeclared from the traits above to add #[Gedmo\Translatable].
     * The attribute can't go on the traits themselves, they're shared with non-translatable entities.
     */
    #[Gedmo\Translatable]
    #[ORM\Column(name: 'title', type: Types::STRING, length: 255, nullable: true)]
    private ?string $title = null;

    #[ORM\OneToMany(targetEntity: FaqItem::class, mappedBy: 'faq', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $items;

    public function __construct()
    {
        $this->translations = new ArrayCollection();
        $this->items        = new ArrayCollection();
    }

    public function __toString(): string
    {
        return $this->getTitle() ?? 'New entity';
    }

    public function isShowTitle(): ?bool
    {
        return $this->showTitle;
    }

    public function setShowTitle(bool $showTitle): static
    {
        $this->showTitle = $showTitle;

        return $this;
    }

    public function getSite(): ?Site
    {
        return $this->site;
    }

    public function setSite(?Site $site): static
    {
        $this->site = $site;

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
     * @return Collection<int, FaqTranslation>
     */
    public function getTranslations(): Collection
    {
        return $this->translations;
    }

    public function addTranslation(FaqTranslation $translation): static
    {
        if (!$this->translations->contains($translation)) {
            $this->translations->add($translation);
            $translation->setObject($this);
        }

        return $this;
    }

    public function removeTranslation(FaqTranslation $translation): static
    {
        if ($this->translations->removeElement($translation)) {
            // set the owning side to null (unless already changed)
            if ($translation->getObject() === $this) {
                $translation->setObject(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, FaqItem>
     */
    public function getItems(): Collection
    {
        return $this->items;
    }

    public function addItem(FaqItem $item): static
    {
        if (!$this->items->contains($item)) {
            $this->items->add($item);
            $item->setFaq($this);
        }

        return $this;
    }

    public function removeItem(FaqItem $item): static
    {
        if ($this->items->removeElement($item)) {
            // set the owning side to null (unless already changed)
            if ($item->getFaq() === $this) {
                $item->setFaq(null);
            }
        }

        return $this;
    }
}
