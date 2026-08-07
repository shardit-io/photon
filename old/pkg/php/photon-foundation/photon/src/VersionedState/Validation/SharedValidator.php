<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Validation;

use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator as ValidatorFacade;

final class SharedValidator
{
    /**
     * @param  array<int, string>  $fields
     * @param  array<string, mixed>  $rules
     * @param  array<string, string>  $messages
     * @param  array<string, string>  $attributes
     */
    private function __construct(
        private array $fields = [],
        private array $rules = [],
        private array $messages = [],
        private array $attributes = [],
    ) {}

    /**
     * @param  array<int, string>  $fields
     */
    public static function for(array $fields = []): self
    {
        return new self(fields: $fields);
    }

    /**
     * @param  array<string, mixed>  $rules
     */
    public function rules(array $rules): self
    {
        $this->rules = $rules;

        if ($this->fields === []) {
            $this->fields = array_keys($rules);
        }

        return $this;
    }

    /**
     * @param  array<string, string>  $messages
     */
    public function messages(array $messages): self
    {
        $this->messages = $messages;

        return $this;
    }

    /**
     * @param  array<string, string>  $attributes
     */
    public function attributes(array $attributes): self
    {
        $this->attributes = $attributes;

        return $this;
    }

    /**
     * @return array<int, string>
     */
    public function fields(): array
    {
        return $this->fields;
    }

    /**
     * @return array<string, mixed>
     */
    public function rulesForFilament(): array
    {
        return $this->rules;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function validate(array $input): array
    {
        return $this->make($input)->validate();
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function validated(string $field, mixed $value, array $context = []): mixed
    {
        return Arr::get($this->validate([
            ...$context,
            $field => $value,
        ]), $field);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function make(array $input): ValidatorContract
    {
        return ValidatorFacade::make($input, $this->rules, $this->messages, $this->attributes);
    }
}
