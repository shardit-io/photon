<?php

namespace Init\Parties\Filament\YandexMap;

use Closure;
use Filament\Forms\Components\Field;

class YandexMapPoint extends Field
{
    protected string $view = 'parties::filament.components.yandex-map-point';

    protected string | Closure | null $latitudeField = null;

    protected string | Closure | null $longitudeField = null;

    protected float | Closure | null $defaultLatitude = null;

    protected float | Closure | null $defaultLongitude = null;

    protected float | int | Closure | null $defaultZoom = 14;

    protected string | Closure | null $lang = 'ru_RU';

    protected string | Closure | null $height = '380px';

    protected int | Closure | null $inputDebounce = 400;

    public function latitudeField(string | Closure | null $field): static
    {
        $this->latitudeField = $field;

        return $this;
    }

    public function longitudeField(string | Closure | null $field): static
    {
        $this->longitudeField = $field;

        return $this;
    }

    public function coordinatesFields(string | Closure | null $latitudeField, string | Closure | null $longitudeField): static
    {
        $this->latitudeField($latitudeField);
        $this->longitudeField($longitudeField);

        return $this;
    }

    public function defaultLatitude(float | Closure | null $latitude): static
    {
        $this->defaultLatitude = $latitude;

        return $this;
    }

    public function defaultLongitude(float | Closure | null $longitude): static
    {
        $this->defaultLongitude = $longitude;

        return $this;
    }

    public function defaultCoordinates(float | Closure | null $latitude, float | Closure | null $longitude): static
    {
        $this->defaultLatitude($latitude);
        $this->defaultLongitude($longitude);

        return $this;
    }

    public function defaultZoom(float | int | Closure | null $zoom): static
    {
        $this->defaultZoom = $zoom;

        return $this;
    }

    public function lang(string | Closure | null $lang): static
    {
        $this->lang = $lang;

        return $this;
    }

    public function height(string | Closure | null $height): static
    {
        $this->height = $height;

        return $this;
    }

    public function inputDebounce(int | Closure | null $milliseconds): static
    {
        $this->inputDebounce = $milliseconds;

        return $this;
    }

    public function getLatitudeField(): ?string
    {
        return $this->evaluate($this->latitudeField);
    }

    public function getLongitudeField(): ?string
    {
        return $this->evaluate($this->longitudeField);
    }

    public function getDefaultLatitude(): ?float
    {
        $value = $this->evaluate($this->defaultLatitude);

        return $value !== null ? (float) $value : null;
    }

    public function getDefaultLongitude(): ?float
    {
        $value = $this->evaluate($this->defaultLongitude);

        return $value !== null ? (float) $value : null;
    }

    public function getDefaultZoom(): float | int | null
    {
        return $this->evaluate($this->defaultZoom);
    }

    public function getLang(): ?string
    {
        return $this->evaluate($this->lang);
    }

    public function getHeight(): ?string
    {
        return $this->evaluate($this->height);
    }

    public function getInputDebounce(): ?int
    {
        $value = $this->evaluate($this->inputDebounce);

        return $value !== null ? (int) $value : null;
    }
}
