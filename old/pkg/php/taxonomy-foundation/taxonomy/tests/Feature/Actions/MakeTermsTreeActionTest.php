<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Init\Taxonomy\Actions\MakeTermsTreeAction;
use Init\Taxonomy\Models\Taxonomy;
use Init\Taxonomy\Models\TaxonomyTerm;

uses(RefreshDatabase::class);

it('resolves MakeTermsTreeAction from the container', function () {
    expect(app(MakeTermsTreeAction::class))->toBeInstanceOf(MakeTermsTreeAction::class);
});

it('returns translated tree nodes for the active locale', function () {
    $taxonomy = Taxonomy::query()->create([
        'code' => 'topics',
        'ru' => [
            'name' => 'Темы',
            'description' => 'Русское описание',
        ],
        'en' => [
            'name' => 'Topics',
            'description' => 'English description',
        ],
    ]);

    $parent = TaxonomyTerm::query()->create([
        'taxonomy_id' => $taxonomy->getKey(),
        'slug' => 'backend',
        'sort_order' => 1,
        'ru' => [
            'name' => 'Бэкенд',
            'description' => 'Русский parent',
        ],
        'en' => [
            'name' => 'Backend',
            'description' => 'English parent',
        ],
    ]);

    $child = new TaxonomyTerm([
        'taxonomy_id' => $taxonomy->getKey(),
        'slug' => 'laravel',
        'sort_order' => 2,
        'ru' => [
            'name' => 'Ларавел',
            'description' => 'Русский child',
        ],
        'en' => [
            'name' => 'Laravel',
            'description' => 'English child',
        ],
    ]);
    $child->appendToNode($parent)->save();

    App::setLocale('en');

    $tree = app(MakeTermsTreeAction::class)->byTaxonomyCode('topics');

    expect($tree)->toHaveCount(1)
        ->and($tree->first()->name)->toBe('Backend')
        ->and($tree->first()->children)->toHaveCount(1)
        ->and($tree->first()->children->first()->name)->toBe('Laravel')
        ->and($tree->first()->children->first()->description)->toBe('English child');
});
