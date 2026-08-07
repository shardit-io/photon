<?php

namespace Init\Publication\Filament\Cluster\Resources\Publications;

use Illuminate\Support\Str;
use Init\Publication\Support\PublicationEntityRegistry;

class GeneratedPublicationResourceRegistry
{
    /**
     * @var array<string, class-string>
     */
    protected static array $resourceClasses = [];

    /**
     * @return array<int, class-string>
     */
    public static function resources(): array
    {
        static::boot();

        return array_values(static::$resourceClasses);
    }

    /**
     * @return class-string<PublicationResource>|null
     */
    public static function forEntity(string $entityCode): ?string
    {
        static::boot();

        return static::$resourceClasses[$entityCode.':posts'] ?? null;
    }

    protected static function boot(): void
    {
        if (static::$resourceClasses !== []) {
            return;
        }

        $sort = 10;

        foreach (PublicationEntityRegistry::all() as $entityCode => $entity) {
            $classBase = Str::of($entityCode)
                ->replaceMatches('/[^A-Za-z0-9]+/', ' ')
                ->studly()
                ->value();

            if ($classBase === '') {
                continue;
            }

            $namespace = 'Init\\Publication\\Filament\\Cluster\\Resources\\Publications\\Generated';
            $resourceClass = $namespace.'\\'.$classBase.'PublicationResource';
            $categoryResourceClass = $namespace.'\\'.$classBase.'PublicationCategoryResource';
            $tagResourceClass = $namespace.'\\'.$classBase.'PublicationTagResource';

            if (! class_exists($resourceClass, false)) {
                $groupLabel = var_export((string) ($entity['label'] ?? $entityCode), true);
                $postNavigationLabel = var_export('Публикации', true);
                $categoryNavigationLabel = var_export('Категории', true);
                $tagNavigationLabel = var_export('Теги', true);
                $modelLabel = var_export((string) ($entity['singular_label'] ?? 'Публикация'), true);
                $pluralModelLabel = var_export((string) ($entity['plural_label'] ?? ($entity['label'] ?? 'Публикации')), true);
                $slug = var_export($entityCode, true);
                $categorySlug = var_export($entityCode.'-categories', true);
                $tagSlug = var_export($entityCode.'-tags', true);
                $entityCodeLiteral = var_export($entityCode, true);
                $postSortLiteral = $sort;
                $categorySortLiteral = $sort + 1;
                $tagSortLiteral = $sort + 2;

                eval("
namespace {$namespace};

class {$classBase}PublicationResource extends \\Init\\Publication\\Filament\\Cluster\\Resources\\Publications\\EntityPublicationResource
{
    protected static ?string \$entityCode = {$entityCodeLiteral};
    protected static ?string \$slug = {$slug};
    protected static string|\\UnitEnum|null \$navigationGroup = {$groupLabel};
    protected static ?string \$navigationLabel = {$postNavigationLabel};
    protected static ?int \$navigationSort = {$postSortLiteral};
    protected static ?string \$modelLabel = {$modelLabel};
    protected static ?string \$pluralModelLabel = {$pluralModelLabel};

    protected static function publicationListPageClass(): string
    {
        return {$classBase}ListPublications::class;
    }

    protected static function publicationCreatePageClass(): string
    {
        return {$classBase}CreatePublication::class;
    }

    protected static function publicationEditPageClass(): string
    {
        return {$classBase}EditPublication::class;
    }
}

class {$classBase}ListPublications extends \\Init\\Publication\\Filament\\Cluster\\Resources\\Publications\\Pages\\ListPublications
{
    protected static string \$resource = {$classBase}PublicationResource::class;
}

class {$classBase}CreatePublication extends \\Init\\Publication\\Filament\\Cluster\\Resources\\Publications\\Pages\\CreatePublication
{
    protected static string \$resource = {$classBase}PublicationResource::class;
}

class {$classBase}EditPublication extends \\Init\\Publication\\Filament\\Cluster\\Resources\\Publications\\Pages\\EditPublication
{
    protected static string \$resource = {$classBase}PublicationResource::class;
}

class {$classBase}PublicationCategoryResource extends \\Init\\Publication\\Filament\\Cluster\\Resources\\PublicationCategories\\EntityPublicationCategoryResource
{
    protected static ?string \$entityCode = {$entityCodeLiteral};
    protected static ?string \$slug = {$categorySlug};
    protected static string|\\UnitEnum|null \$navigationGroup = {$groupLabel};
    protected static ?string \$navigationLabel = {$categoryNavigationLabel};
    protected static ?int \$navigationSort = {$categorySortLiteral};
    protected static ?string \$modelLabel = 'Категория';
    protected static ?string \$pluralModelLabel = 'Категории';

    public static function getPages(): array
    {
        return [
            'index' => {$classBase}ListPublicationCategories::route('/'),
            'create' => {$classBase}CreatePublicationCategory::route('/create'),
            'edit' => {$classBase}EditPublicationCategory::route('/{record}/edit'),
        ];
    }
}

class {$classBase}ListPublicationCategories extends \\Init\\Publication\\Filament\\Cluster\\Resources\\PublicationCategories\\Pages\\ListPublicationCategories
{
    protected static string \$resource = {$classBase}PublicationCategoryResource::class;
}

class {$classBase}CreatePublicationCategory extends \\Init\\Publication\\Filament\\Cluster\\Resources\\PublicationCategories\\Pages\\CreatePublicationCategory
{
    protected static string \$resource = {$classBase}PublicationCategoryResource::class;
}

class {$classBase}EditPublicationCategory extends \\Init\\Publication\\Filament\\Cluster\\Resources\\PublicationCategories\\Pages\\EditPublicationCategory
{
    protected static string \$resource = {$classBase}PublicationCategoryResource::class;
}

class {$classBase}PublicationTagResource extends \\Init\\Publication\\Filament\\Cluster\\Resources\\PublicationTags\\EntityPublicationTagResource
{
    protected static ?string \$entityCode = {$entityCodeLiteral};
    protected static ?string \$slug = {$tagSlug};
    protected static string|\\UnitEnum|null \$navigationGroup = {$groupLabel};
    protected static ?string \$navigationLabel = {$tagNavigationLabel};
    protected static ?int \$navigationSort = {$tagSortLiteral};
    protected static ?string \$modelLabel = 'Тег';
    protected static ?string \$pluralModelLabel = 'Теги';

    public static function getPages(): array
    {
        return [
            'index' => {$classBase}ListPublicationTags::route('/'),
            'create' => {$classBase}CreatePublicationTag::route('/create'),
            'edit' => {$classBase}EditPublicationTag::route('/{record}/edit'),
        ];
    }
}

class {$classBase}ListPublicationTags extends \\Init\\Publication\\Filament\\Cluster\\Resources\\PublicationTags\\Pages\\ListPublicationTags
{
    protected static string \$resource = {$classBase}PublicationTagResource::class;
}

class {$classBase}CreatePublicationTag extends \\Init\\Publication\\Filament\\Cluster\\Resources\\PublicationTags\\Pages\\CreatePublicationTag
{
    protected static string \$resource = {$classBase}PublicationTagResource::class;
}

class {$classBase}EditPublicationTag extends \\Init\\Publication\\Filament\\Cluster\\Resources\\PublicationTags\\Pages\\EditPublicationTag
{
    protected static string \$resource = {$classBase}PublicationTagResource::class;
}
");
            }

            static::$resourceClasses[$entityCode.':posts'] = $resourceClass;
            static::$resourceClasses[$entityCode.':categories'] = $categoryResourceClass;
            static::$resourceClasses[$entityCode.':tags'] = $tagResourceClass;
            $sort += 10;
        }
    }
}
