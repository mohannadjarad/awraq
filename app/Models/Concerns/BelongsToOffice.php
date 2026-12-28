<?php

namespace App\Models\Concerns;

use App\Models\Office;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToOffice
{
    public static function bootBelongsToOffice(): void
    {
        static::addGlobalScope('office', function (Builder $builder) {
            $user = auth()->user();

            if ($user && $user->office_id) {
                $builder->where($builder->getModel()->getTable().'.office_id', $user->office_id);
            }
        });

        static::creating(function (Model $model) {
            $user = auth()->user();

            if (empty($model->office_id) && $user && $user->office_id) {
                $model->office_id = $user->office_id;
            }
        });
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }
}
