<?php

namespace App\Enums;

/**
 * Shared label logic: every enum value is translated from lang/{locale}/enums.php.
 */
trait Concerns
{
    abstract public static function translationKey(): string;

    public function label(): string
    {
        return __('enums.'.static::translationKey().'.'.$this->value);
    }

    public function getLabel(): ?string
    {
        return $this->label();
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
