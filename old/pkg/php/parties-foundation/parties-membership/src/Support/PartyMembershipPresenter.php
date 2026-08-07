<?php

namespace Init\Parties\Membership\Support;

use Illuminate\Database\Eloquent\Model;
use Init\Parties\Models\Party;

class PartyMembershipPresenter
{
    public static function partyLabel(?Party $party): string
    {
        if (! $party) {
            return 'Неизвестный участник';
        }

        $organization = $party->organizationProfile?->full_legal_name ?: $party->organizationProfile?->short_name;
        $person = trim(implode(' ', array_filter([
            $party->personProfile?->last_name,
            $party->personProfile?->first_name,
            $party->personProfile?->middle_name,
        ])));

        return $organization ?: $person ?: sprintf('Party #%s', $party->getKey());
    }

    public static function userLabel(?Model $user): string
    {
        if (! $user) {
            return 'Неизвестный пользователь';
        }

        $personName = trim(implode(' ', array_filter([
            static::stringAttribute($user, 'last_name'),
            static::stringAttribute($user, 'first_name'),
            static::stringAttribute($user, 'middle_name'),
        ])));

        $labelParts = array_filter([
            $personName ?: static::stringAttribute($user, 'name'),
            static::stringAttribute($user, 'email'),
            static::stringAttribute($user, 'username'),
        ]);

        return filled($labelParts)
            ? implode(' / ', array_unique($labelParts))
            : sprintf('%s #%s', class_basename($user), $user->getKey());
    }

    protected static function stringAttribute(Model $model, string $attribute): ?string
    {
        $value = $model->getAttribute($attribute);

        return is_string($value) && filled($value) ? $value : null;
    }
}
