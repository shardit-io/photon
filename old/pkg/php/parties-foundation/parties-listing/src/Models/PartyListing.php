<?php

namespace Init\Parties\Listing\Models;

use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Init\Parties\Listing\Enums\PartyListingStatus;
use Init\Parties\Models\Party;
use Init\Taxonomy\Models\TaxonomyTerm;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

/**
 * @property string $id
 * @property string $party_id
 * @property string $display_name
 * @property string $slug
 * @property string|null $description
 * @property string $subject_type
 * @property string $subject_id
 * @property array<array-key, mixed>|null $meta
 * @property PartyListingStatus $status
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection<int, \Spatie\MediaLibrary\MediaCollections\Models\Media> $media
 * @property-read int|null $media_count
 * @property-read Party $party
 * @property-read Model|\Eloquent $subject
 * @property-read \Kalnoy\Nestedset\Collection<int, TaxonomyTerm> $terms
 * @property-read int|null $terms_count
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyListing newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyListing newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyListing query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyListing whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyListing whereDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyListing whereDisplayName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyListing whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyListing whereMeta($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyListing wherePartyId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyListing whereSlug($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyListing whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyListing whereSubjectId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyListing whereSubjectType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyListing whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class PartyListing extends Model implements HasMedia, TranslatableContract
{
    use Translatable;
    use HasUuids, HasSlug;
    use InteractsWithMedia;

    public array $translatedAttributes = [
        'display_name',
        'description',
    ];

    protected $fillable = [
        'party_id',
        'slug',
        'meta',
        'type',
        'status',
        'subject_id',
        'subject_type',
    ];

    protected $casts = [
        'meta' => 'array',
        'status' => PartyListingStatus::class,
    ];

    protected static function booted(): void
    {
        static::saving(function (PartyListing $listing): void {
            $subject = $listing->subject ?? $listing->subject()->getResults();

            if ($subject instanceof Party) {
                $listing->party_id = $subject->getKey();

                return;
            }

            if (filled($subject?->party_id)) {
                $listing->party_id = $subject->party_id;
            }
        });
    }

    /**
     * Relationships
     */

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function terms(): MorphToMany
    {
        return $this->morphToMany(
            TaxonomyTerm::class,
            'termable',
            'termables',
            'termable_id',
            'taxonomy_term_id'
        );
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Contracts
     */

    public function registerMediaCollections(): void
    {

        $this->addMediaCollection('images')
            ->useDisk('public');
    }

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom('display_name')
            ->saveSlugsTo('slug');
    }
}
