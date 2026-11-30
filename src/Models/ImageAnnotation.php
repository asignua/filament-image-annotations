<?php

declare(strict_types=1);

namespace Asignua\FilamentImageAnnotations\Models;

use Asignua\FilamentImageAnnotations\Casts\UnescapedJson;
use Asignua\FilamentImageAnnotations\Relations\ModelKeyBelongsTo;
use Asignua\FilamentImageAnnotations\Relations\ModelKeyMorphTo;
use Asignua\FilamentImageAnnotations\Support\Keys;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * @property int $id
 * @property string $ulid
 * @property string $annotatable_type
 * @property int|string $annotatable_id an int for integer keys, a UUID / ULID string as is
 * @property string|null $key
 * @property int|string|null $user_id
 * @property array{v: int, items: list<array<string, mixed>>}|null $shapes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ImageAnnotation extends Model
{
    protected $guarded = [];

    public function getTable(): string
    {
        return (string) config('filament-image-annotations.table', 'image_annotations');
    }

    protected static function booted(): void
    {
        static::creating(function (self $annotation): void {
            if (!$annotation->ulid) {
                $annotation->ulid = (string) Str::ulid();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'shapes' => UnescapedJson::class,
        ];
    }

    /**
     * The annotated record's key: an int for integer keys, a UUID / ULID string as is. Written as a string, which
     * fits the string column of 1.5 and the integer column of older installs alike.
     *
     * @return Attribute<int|string|null, int|string|null>
     */
    protected function annotatableId(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value): int|string|null => Keys::normalize($value),
            set: fn (int|string|null $value): ?string => Keys::column($value),
        );
    }

    /**
     * The last editor's key: an int for integer user keys, a UUID / ULID string as is.
     *
     * @return Attribute<int|string|null, int|string|null>
     */
    protected function userId(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value): int|string|null => Keys::normalize($value),
            set: fn (int|string|null $value): ?string => Keys::column($value),
        );
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function annotatable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<Authenticatable&Model, $this>
     */
    public function user(): BelongsTo
    {
        /** @var class-string<Authenticatable&Model> $model */
        $model = config('filament-image-annotations.user_model')
            ?? config('auth.providers.'.config('auth.guards.'.config('auth.defaults.guard').'.provider').'.model')
            ?? throw new RuntimeException('No user model: set filament-image-annotations.user_model.');

        return $this->belongsTo($model, 'user_id');
    }

    /**
     * The stored keys read back model-unaware ("42" → 42); the relations bind them in the key type of the model they
     * lead to (PostgreSQL does not compare a varchar key with an integer).
     *
     * @template TRelatedModel of Model
     * @template TDeclaringModel of Model
     *
     * @param Builder<TRelatedModel> $query
     * @param TDeclaringModel        $parent
     * @param string                 $foreignKey
     * @param string                 $ownerKey
     * @param string                 $type
     * @param string                 $relation
     *
     * @return ModelKeyMorphTo<TRelatedModel, TDeclaringModel>
     */
    protected function newMorphTo(Builder $query, Model $parent, $foreignKey, $ownerKey, $type, $relation)
    {
        return new ModelKeyMorphTo($query, $parent, $foreignKey, $ownerKey, $type, $relation);
    }

    /**
     * @template TRelatedModel of Model
     * @template TDeclaringModel of Model
     *
     * @param Builder<TRelatedModel> $query
     * @param TDeclaringModel        $child
     * @param string                 $foreignKey
     * @param string                 $ownerKey
     * @param string                 $relation
     *
     * @return ModelKeyBelongsTo<TRelatedModel, TDeclaringModel>
     */
    protected function newBelongsTo(Builder $query, Model $child, $foreignKey, $ownerKey, $relation)
    {
        // whereHasMorph('annotatable', …) builds a belongsTo() on `annotatable_id` per type: a string column against the
        // host's integer / uuid key.
        return (new ModelKeyBelongsTo($query, $child, $foreignKey, $ownerKey, $relation))->compareAsText($foreignKey === 'annotatable_id');
    }
}
