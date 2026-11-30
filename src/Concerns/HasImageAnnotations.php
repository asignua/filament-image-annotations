<?php

declare(strict_types=1);

namespace Asignua\FilamentImageAnnotations\Concerns;

use Asignua\FilamentImageAnnotations\Models\ImageAnnotation;
use Asignua\FilamentImageAnnotations\Relations\StringKeyMorphMany;
use Asignua\FilamentImageAnnotations\Support\Keys;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * For host models whose image is a path in a column (ModelPathImageSource): removes the annotation rows
 * together with the record.
 *
 * @mixin Model
 */
trait HasImageAnnotations
{
    public static function bootHasImageAnnotations(): void
    {
        static::deleting(function (Model $model): void {
            // A soft-deleted record can come back; its annotations stay.
            if (method_exists($model, 'isForceDeleting') && !$model->isForceDeleting()) {
                return;
            }

            // The key as a string: `annotatable_id` is a string column since 1.5 (PostgreSQL does not compare it with an int).
            ImageAnnotation::query()
                ->where('annotatable_type', $model->getMorphClass())
                ->where('annotatable_id', Keys::column($model->getKey()))
                ->delete();
        });
    }

    /**
     * Binds the record key as a string, lazy and eager: `annotatable_id` is a string column since 1.5, and PostgreSQL
     * does not compare it with an integer ({@see StringKeyMorphMany}).
     *
     * @return StringKeyMorphMany<ImageAnnotation, $this>
     */
    public function imageAnnotations(): MorphMany
    {
        $instance = $this->newRelatedInstance(ImageAnnotation::class);

        return new StringKeyMorphMany($instance->newQuery(), $this, $instance->qualifyColumn('annotatable_type'), $instance->qualifyColumn('annotatable_id'), $this->getKeyName());
    }
}
