<?php

namespace Init\Review\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

enum ReviewStatus: string implements HasLabel, HasColor, HasIcon
{
    case DRAFT = 'draft';
    case PENDING = 'pending';
    case PUBLISHED = 'published';
    case REJECTED = 'rejected';
    case ARCHIVED = 'archived';

    public function getLabel(): string
    {
        return match ($this) {
            self::DRAFT => 'Черновик',
            self::PENDING => 'На модерации',
            self::PUBLISHED => 'Опубликован',
            self::REJECTED => 'Отклонен',
            self::ARCHIVED => 'Архивирован',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::DRAFT => 'gray',
            self::PENDING => 'warning',
            self::PUBLISHED => 'success',
            self::REJECTED => 'danger',
            self::ARCHIVED => 'gray',
        };
    }

    public function getIcon(): ?string
    {
        return match ($this) {
            self::DRAFT => 'heroicon-m-pencil-square',
            self::PENDING => 'heroicon-m-clock',
            self::PUBLISHED => 'heroicon-m-check-badge',
            self::REJECTED => 'heroicon-m-x-circle',
            self::ARCHIVED => 'heroicon-m-archive-box',
        };
    }

    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->getLabel();
        }

        return $options;
    }
}
