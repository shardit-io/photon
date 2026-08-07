<?php

declare(strict_types=1);

namespace Tests\Fixtures\PhpStan\NoDirectWrites;

use Illuminate\Database\Eloquent\Model;

/**
 * @method static static create(array<string, mixed> $attributes = [])
 * @method static \Illuminate\Database\Eloquent\Builder query()
 */
final class FixtureModel extends Model
{
    protected $guarded = [];
}
