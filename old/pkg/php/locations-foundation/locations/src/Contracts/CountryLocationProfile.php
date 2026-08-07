<?php

namespace Init\Locations\Contracts;

interface CountryLocationProfile
{
    public function code(): string;

    /**
     * @return array{name:string, native_name:?string, flag:?string}
     */
    public function country(): array;

    public function extractUrl(): string;

    /**
     * @return list<array{
     *     name:string,
     *     type:string,
     *     source:string,
     *     where:string,
     *     name_tags?:list<string>,
     *     native_name_tags?:list<string>,
     *     allowed_name_tags?:list<string>,
     *     skip_if_name_exists_for_types?:list<string>,
     *     searchable?:bool,
     *     require_allowed_name_script?:bool
     * }>
     */
    public function normalizationRules(): array;

    /**
     * @return array<string, list<string>>
     */
    public function parentResolutionMap(): array;
}
