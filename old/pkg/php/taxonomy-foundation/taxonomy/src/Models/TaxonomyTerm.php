<?php

namespace Init\Taxonomy\Models;

use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Kalnoy\Nestedset\NodeTrait;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

/**
 * @property string $id
 * @property string $taxonomy_id
 * @property int $_lft
 * @property int $_rgt
 * @property string|null $parent_id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property int $sort_order
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Kalnoy\Nestedset\Collection<int, TaxonomyTerm> $children
 * @property-read int|null $children_count
 * @property-read TaxonomyTerm|null $parent
 * @property-read \Init\Taxonomy\Models\Taxonomy $taxonomy
 * @method static \Kalnoy\Nestedset\Collection<int, static> all($columns = ['*'])
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm ancestorsAndSelf($id, array $columns = [])
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm ancestorsOf($id, array $columns = [])
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm applyNestedSetScope(?string $table = null)
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm countErrors()
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm d()
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm defaultOrder(string $dir = 'asc')
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm descendantsAndSelf($id, array $columns = [])
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm descendantsOf($id, array $columns = [], $andSelf = false)
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm fixSubtree($root)
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm fixTree($root = null)
 * @method static \Kalnoy\Nestedset\Collection<int, static> get($columns = ['*'])
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm getNodeData($id, $required = false)
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm getPlainNodeData($id, $required = false)
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm getTotalErrors()
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm hasChildren()
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm hasParent()
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm isBroken()
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm leaves(array $columns = [])
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm makeGap(int $cut, int $height)
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm moveNode($key, $position)
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm newModelQuery()
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm newQuery()
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm orWhereAncestorOf(bool $id, bool $andSelf = false)
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm orWhereDescendantOf($id)
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm orWhereNodeBetween($values)
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm orWhereNotDescendantOf($id)
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm query()
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm rebuildSubtree($root, array $data, $delete = false)
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm rebuildTree(array $data, $delete = false, $root = null)
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm reversed()
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm root(array $columns = [])
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm whereAncestorOf($id, $andSelf = false, $boolean = 'and')
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm whereAncestorOrSelf($id)
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm whereCreatedAt($value)
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm whereDescendantOf($id, $boolean = 'and', $not = false, $andSelf = false)
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm whereDescendantOrSelf(string $id, string $boolean = 'and', string $not = false)
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm whereDescription($value)
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm whereId($value)
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm whereIsAfter($id, $boolean = 'and')
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm whereIsBefore($id, $boolean = 'and')
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm whereIsLeaf()
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm whereIsRoot()
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm whereLft($value)
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm whereName($value)
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm whereNodeBetween($values, $boolean = 'and', $not = false, $query = null)
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm whereNotDescendantOf($id)
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm whereParentId($value)
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm whereRgt($value)
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm whereSlug($value)
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm whereSortOrder($value)
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm whereTaxonomyId($value)
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm whereUpdatedAt($value)
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm withDepth(string $as = 'depth')
 * @method static \Kalnoy\Nestedset\QueryBuilder<static>|TaxonomyTerm withoutRoot()
 * @mixin \Eloquent
 */
class TaxonomyTerm extends Model implements TranslatableContract
{
    use Translatable;
    use HasUuids, HasSlug, NodeTrait;

    public array $translatedAttributes = [
        'name',
        'description',
    ];

    protected $fillable = [
        'taxonomy_id',
        'parent_id',
        'slug',
        'sort_order',
    ];

    public function taxonomy()
    {
        return $this->belongsTo(Taxonomy::class);
    }

    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    protected function getScopeAttributes()
    {
        return ['taxonomy_id'];
    }

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom('name')
            ->saveSlugsTo('slug');
    }
}
