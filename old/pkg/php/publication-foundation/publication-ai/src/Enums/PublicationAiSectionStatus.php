<?php

namespace Init\PublicationAi\Enums;

enum PublicationAiSectionStatus: string
{
    case PENDING = 'pending';
    case GENERATING = 'generating';
    case COMPLETED = 'completed';
    case FAILED = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Ожидает',
            self::GENERATING => 'Генерируется',
            self::COMPLETED => 'Готово',
            self::FAILED => 'Ошибка',
        };
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::PENDING => 'gray',
            self::GENERATING => 'primary',
            self::COMPLETED => 'success',
            self::FAILED => 'danger',
        };
    }
}
