<?php

namespace Init\Parties\Membership\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class PartyMembershipUserConfig
{
    public static function modelClass(): string
    {
        $model = config('parties-membership.user_model') ?: config('auth.providers.users.model');

        if (! is_string($model) || blank($model) || (! class_exists($model))) {
            throw new RuntimeException('Unable to resolve user model for parties-membership.');
        }

        if (! is_subclass_of($model, Model::class)) {
            throw new RuntimeException(sprintf(
                'Configured user model [%s] must extend [%s].',
                $model,
                Model::class,
            ));
        }

        return $model;
    }

    public static function newModel(): Model
    {
        $modelClass = static::modelClass();

        return new $modelClass();
    }

    public static function labelAttribute(): string
    {
        $configured = config('parties-membership.user_label_attribute');

        if (is_string($configured) && filled($configured)) {
            return $configured;
        }

        foreach (['email', 'name'] as $column) {
            if (static::hasColumn($column)) {
                return $column;
            }
        }

        return static::newModel()->getKeyName();
    }

    protected static function hasColumn(string $column): bool
    {
        $model = static::newModel();

        return Schema::hasColumn($model->getTable(), $column);
    }
}
