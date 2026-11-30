<?php

declare(strict_types=1);

namespace Asignua\FilamentImageAnnotations\Relations;

use Asignua\FilamentImageAnnotations\Support\Keys;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * `user()` of an annotation (and of a Pro comment). The stored user key reads back model-unaware ("42" → 42), so before
 * it reaches the user table it is turned into the user model's key type: "42" of a string-keyed user stays "42"
 * (PostgreSQL does not compare a varchar key with an integer).
 *
 * @template TRelatedModel of Model
 * @template TDeclaringModel of Model
 *
 * @extends BelongsTo<TRelatedModel, TDeclaringModel>
 */
class ModelKeyBelongsTo extends BelongsTo
{
    protected function getForeignKeyFrom(Model $model)
    {
        $key = parent::getForeignKeyFrom($model);

        return $key === null ? null : Keys::forModel($this->related, $key);
    }
}
