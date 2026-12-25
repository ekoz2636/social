<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Auth\EloquentUserProvider as OriginalEloquentUserProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CustomUserProvider extends OriginalEloquentUserProvider
{
    /**
     * Get a new query builder for the model instance.
     *
     * @param  Model|null  $model
     *
     * @return Builder
     */
    protected function newModelQuery($model = null)
    {
        return $model === null
            ? ($this->createModel())::withTrashed()->newQuery()
            : $model::withTrashed()->newQuery();
    }
}
