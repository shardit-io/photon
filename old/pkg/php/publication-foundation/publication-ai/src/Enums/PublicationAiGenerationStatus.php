<?php

namespace Init\PublicationAi\Enums;

enum PublicationAiGenerationStatus: string
{
    case DRAFT = 'draft';
    case OUTLINE_PENDING_APPROVAL = 'outline_pending_approval';
    case OUTLINE_APPROVED = 'outline_approved';
    case SECTIONS_QUEUED = 'sections_queued';
    case GENERATING_SECTIONS = 'generating_sections';
    case COMPLETED = 'completed';
    case FAILED = 'failed';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Черновик',
            self::OUTLINE_PENDING_APPROVAL => 'Ждет согласования outline',
            self::OUTLINE_APPROVED => 'Outline согласован',
            self::SECTIONS_QUEUED => 'Секции поставлены в очередь',
            self::GENERATING_SECTIONS => 'Генерация секций',
            self::COMPLETED => 'Завершено',
            self::FAILED => 'Ошибка',
            self::CANCELLED => 'Отменено',
        };
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::DRAFT => 'gray',
            self::OUTLINE_PENDING_APPROVAL => 'warning',
            self::OUTLINE_APPROVED => 'info',
            self::SECTIONS_QUEUED, self::GENERATING_SECTIONS => 'primary',
            self::COMPLETED => 'success',
            self::FAILED => 'danger',
            self::CANCELLED => 'gray',
        };
    }
}
