<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Auth\EloquentUserProvider as OriginalEloquentUserProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class CustomUserProvider extends OriginalEloquentUserProvider
{
    /**
     * Get a new query builder for the model instance, including soft deleted ones.
     *
     * @template TModel of Model
     *
     * @param TModel|null $model
     *
     * @return Builder<TModel>
     */
    protected function newModelQuery($model = null)
    {
        return parent::newModelQuery($model)->withoutGlobalScope(SoftDeletingScope::class);
    }
}
