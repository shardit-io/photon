<?php

namespace Init\Settings\Enums;

enum LocaleStatus: string
{
    case ACTIVE = 'active';
    case DRAFT = 'draft';
    case INACTIVE = 'inactive';

    public function isEditable(): bool
    {
        return $this !== self::INACTIVE;
    }

    public function isPublic(): bool
    {
        return $this === self::ACTIVE;
    }

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Активная',
            self::DRAFT => 'Черновая',
            self::INACTIVE => 'Неактивная',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return array_reduce(
            self::cases(),
            static function (array $options, self $status): array {
                $options[$status->value] = $status->label();

                return $options;
            },
            [],
        );
    }
}
