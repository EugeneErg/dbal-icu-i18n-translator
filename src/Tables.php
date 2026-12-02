<?php

declare(strict_types=1);

namespace EugeneErg\DbalIcuI18nTranslator;

/**
 * The names of the translator's tables: the same as the Laravel package uses, under a prefix.
 */
final readonly class Tables
{
    public function __construct(public string $prefix = 'icu_i18n_')
    {
    }

    /**
     * @return non-empty-string
     */
    public function groups(): string
    {
        return $this->prefix . 'groups';
    }

    /**
     * @return non-empty-string
     */
    public function translates(): string
    {
        return $this->prefix . 'translates';
    }

    /**
     * @return non-empty-string
     */
    public function groupTranslates(): string
    {
        return $this->prefix . 'group_translates';
    }

    /**
     * @return non-empty-string
     */
    public function paths(): string
    {
        return $this->prefix . 'paths';
    }

    /**
     * @return list<non-empty-string>
     */
    public function all(): array
    {
        return [$this->groups(), $this->translates(), $this->groupTranslates(), $this->paths()];
    }
}
