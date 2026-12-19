<?php

declare(strict_types=1);

namespace App\Twig;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Intl\Exception\MissingResourceException;
use Symfony\Component\Intl\Languages;
use Symfony\Component\Intl\Locales;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigTest;

use function explode;
use function mb_strtolower;
use function mb_strtoupper;
use function mb_ucfirst;

class GeneralExtension extends AbstractExtension
{
    public function __construct(
        #[Autowire('%default_locale%')]
        private readonly string $defaultLocale,
    ) {
    }

    /**
     * @return TwigTest[]
     */
    public function getTests(): array
    {
        return [
            new TwigTest('instanceof', [$this, 'isInstanceOf']),
        ];
    }

    /**
     * @return TwigFilter[]
     */
    public function getFilters(): array
    {
        return [
            new TwigFilter('short_locale_name', [$this, 'shortLocaleName']),
        ];
    }

    public function isInstanceOf(object $var, string $instance): bool
    {
        return $var instanceof $instance;
    }

    /**
     * Short name of a locale: "English (GB)" instead of "English (United Kingdom)".
     * The same rule as App\Admin\AbstractAdmin::transLocaleTitle.
     */
    public function shortLocaleName(string $locale): string
    {
        $parts   = explode('_', $locale);
        $country = mb_strtoupper($parts[1] ?? '');

        try {
            $lang = $locale === $this->defaultLocale
                ? mb_ucfirst(Locales::getName(mb_strtolower($parts[0]), $locale))
                : mb_ucfirst(Languages::getName($locale, $locale));
        } catch (MissingResourceException) {
            return $locale;
        }

        return $lang . ($country !== '' ? ' (' . $country . ')' : '');
    }
}
