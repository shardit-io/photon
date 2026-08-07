<?php

namespace Init\Filament\Extensions\Tables\Columns;

use Filament\Tables\Columns\Column;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class ImageWithTextColumn extends Column
{
    protected string $view = 'core::filament.tables.columns.image-with-text-column';

    protected bool $isCircular = false;

    protected int $imageSize = 28;

    protected ?string $textAttribute = null;

    protected string $aliasAttribute = 'alias';

    protected ?string $disk = null;

    protected ?string $defaultImageUrl = null;

    protected ?string $collection = null;

    protected ?string $imageAttribute = null;

    protected ?string $resourceClass = null;

    protected bool $enableTooltip = false;

    protected ?array $tooltipAttributes = null;

    protected ?array $tooltipLabels = null;

    protected bool $collapseOnMultiple = false;


    private function getDefaultImageUrl(): string
    {
        return 'data:image/svg+xml;base64,' . base64_encode('
            <svg xmlns="http://www.w3.org/2000/svg" width="100" height="100" viewBox="0 0 100 100"><rect width="100" height="100" fill="#e5e7eb"/><text x="50" y="50" font-family="Arial" font-size="12" fill="#9ca3af" text-anchor="middle" dominant-baseline="middle">no-image</text></svg>
        ');
    }

    /**
     * Делает логотип круглым.
     */
    public function circular(bool $circular = true): static
    {
        $this->isCircular = $circular;

        return $this;
    }

    public function collection(string $collection): static
    {
        $this->collection = $collection;

        return $this;
    }

    public function image(string $attribute): static
    {
        $this->imageAttribute = $attribute;

        return $this;
    }

    /**
     * Устанавливает атрибут для текста (например, 'name').
     */
    public function text(string $attribute): static
    {
        $this->textAttribute = $attribute;

        return $this;
    }

    /**
     * Устанавливает размер изображения в пикселях.
     */
    public function imageSize(int $size): static
    {
        $this->imageSize = max(1, $size);

        return $this;
    }

    /**
     * Устанавливает URL изображения по умолчанию.
     */
    public function defaultImageUrl(string $url): static
    {
        $this->defaultImageUrl = $url;

        return $this;
    }

    /**
     * Получает элементы для отображения (может быть коллекция или одиночная модель).
     *
     * @return array<int, mixed>
     */
    public function getItems($record): array
    {
        $state = $this->getState($record);

        if ($state instanceof Collection) {
            return $state->all();
        }

        if ($state instanceof Model) {
            return [$state];
        }

        if (is_array($state)) {
            return $state;
        }

        // Если состояние пустое или имеет неподдерживаемый тип — не рендерим элементы
        return [];
    }

    /**
     * Получает URL изображения для элемента.
     */
    public function getImageUrl($item): ?string
    {
        if ($this->imageAttribute) {
            $imgUrl = data_get($item, $this->imageAttribute);

            return $imgUrl ?: $this->getDefaultImageUrl();
        }

        if (! $this->collection) {
            return $this->getDefaultImageUrl();
        }

        $mediaSource = $item;

        // Если у элемента нет метода getFirstMedia, но есть связанный объект (например, bank),
        // который поддерживает Media Library, используем его.
        if (! method_exists($mediaSource, 'getFirstMedia')) {
            $relatedWithMedia = data_get($item, 'bank');

            if ($relatedWithMedia && method_exists($relatedWithMedia, 'getFirstMedia')) {
                $mediaSource = $relatedWithMedia;
            } else {
                return $this->getDefaultImageUrl();
            }
        }


        $media = $mediaSource->getFirstMedia($this->collection);

        if (! $media) {
            return $this->getDefaultImageUrl();
        }

        if ($media->disk === 'public') {
            return $media->getUrl();
        }

        return route('files.view', ['file' => $media->id]);
    }

    /**
     * Получает текст для элемента.
     */
    public function getText($item): ?string
    {
        if (! $this->textAttribute) {
            return null;
        }

        return $item->{$this->textAttribute} ?? null;
    }

    public function alias(string $attribute): static
    {
        $this->aliasAttribute = $attribute;

        return $this;
    }

    public function getAliasAttribute(): string
    {
        return $this->aliasAttribute;
    }

    public function getAliasValue(mixed $item): ?string
    {
        return data_get($item, $this->aliasAttribute);
    }

    /**
     * Проверяет, является ли логотип круглым.
     */
    public function isCircular(): bool
    {
        return $this->isCircular;
    }

    /**
     * Получает размер изображения.
     */
    public function getImageSize(): int
    {
        return $this->imageSize;
    }

    /**
     * Устанавливает Resource для формирования ссылки на редактирование.
     */
    public function resource(string $resourceClass): static
    {
        $this->resourceClass = $resourceClass;

        return $this;
    }

    /**
     * Включает детальный tooltip с дополнительной информацией.
     */
    public function detailedTooltip(bool $enable = true, ?array $attributes = null): static
    {
        $this->enableTooltip = $enable;
        $this->tooltipAttributes = $attributes;

        return $this;
    }

    /**
     * Устанавливает кастомные labels для атрибутов в tooltip.
     */
    public function tooltipLabels(array $labels): static
    {
        $this->tooltipLabels = $labels;

        return $this;
    }

    /**
     * Получает URL для редактирования записи.
     */
    public function getEditUrl($item): ?string
    {
        if (! $this->resourceClass || ! $item) {
            return null;
        }

        try {
            return $this->resourceClass::getUrl('edit', ['record' => $item->id]);
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Проверяет, включен ли tooltip.
     */
    public function hasTooltip(): bool
    {
        return $this->enableTooltip;
    }

    /**
     * Получает данные для tooltip.
     */
    public function getTooltipData($item): array
    {
        if (! $this->enableTooltip || ! $item) {
            return [];
        }

        $attributes = $this->tooltipAttributes ?? ['position', 'email', 'phone'];
        $data = [];

        foreach ($attributes as $attribute) {
            $value = data_get($item, $attribute);
            if ($value) {
                $data[$attribute] = $value;
            }
        }

        return $data;
    }

    /**
     * Получает label для атрибута tooltip.
     */
    public function getTooltipLabel(string $key): string
    {
        if ($this->tooltipLabels && isset($this->tooltipLabels[$key])) {
            return $this->tooltipLabels[$key];
        }

        // Дефолтные labels
        return match ($key) {
            'position' => 'Должность',
            'email' => 'Email',
            'phone' => 'Телефон',
            default => ucfirst($key),
        };
    }

    public function collapseOnMultiple(bool $condition = true): static
    {
        $this->collapseOnMultiple = $condition;

        return $this;
    }

    public function isCollapseOnMultiple(): bool
    {
        return $this->collapseOnMultiple;
    }
}
