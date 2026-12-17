<?php

declare(strict_types=1);

namespace App\Entity\Site;

use App\Entity\AbstractEntity;
use App\Repository\Site\ContactRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

use function array_filter;
use function implode;
use function is_array;
use function json_encode;
use function preg_match;

use const JSON_UNESCAPED_UNICODE;

#[ORM\Table(name: 'site_contacts')]
#[ORM\Index(name: 'fk_site_id', columns: ['site_id'])]
#[ORM\Entity(repositoryClass: ContactRepository::class)]
class Contact extends AbstractEntity
{
    #[ORM\ManyToOne(targetEntity: Site::class)]
    #[ORM\JoinColumn(name: 'site_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    private ?Site $site = null;

    #[ORM\Column(name: 'context', type: Types::JSON, nullable: true)]
    private ?array $context = null;

    public function __toString(): string
    {
        $labels   = [];
        $labels[] = $this->getCreatedAt() === null ? 'New Entity' : null;

        return implode(' ', array_filter($labels));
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

    public function getContext(): ?array
    {
        return $this->context;
    }

    /**
     * The context as "key: value" lines, for the CSV export.
     */
    public function getContextAsText(): string
    {
        $lines = [];

        foreach ($this->context ?? [] as $key => $value) {
            $lines[] = $key . ': ' . (is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : $value);
        }

        $text = implode("\n", $lines);

        // the context comes from a public form: do not let a spreadsheet run it as a formula
        return preg_match('/^[=+\-@\t\r]/', $text) === 1 ? "'" . $text : $text;
    }

    public function setContext(?array $context): static
    {
        $this->context = $context;

        return $this;
    }
}
