<?php

declare(strict_types=1);

namespace Workbench\App\Models;

use Asignua\FilamentImageAnnotations\Concerns\HasImageAnnotations;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A record keyed by a UUID with an image path in a column. No policy.
 *
 * @property string $id
 * @property string|null $path
 */
class Photo extends Model
{
    use HasImageAnnotations;
    use HasUuids;

    protected $guarded = [];
}
