<?php

declare(strict_types=1);

namespace Asignua\FilamentImageAnnotations\Tests\Feature;

use Asignua\FilamentImageAnnotations\ImageAnnotations;
use Asignua\FilamentImageAnnotations\Models\ImageAnnotation;
use Asignua\FilamentImageAnnotations\Sources\ModelPathImageSource;
use Asignua\FilamentImageAnnotations\Support\Keys;
use Asignua\FilamentImageAnnotations\Tests\TestCase;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Workbench\App\Models\Photo;
use Workbench\App\Models\Post;
use Workbench\App\Models\User;

/**
 * Host models keyed by a UUID / ULID. The suite runs twice (integer user keys, and UUID user keys with
 * FILAMENT_IMAGE_ANNOTATIONS_TEST_USER_KEY=uuid), so every test here holds for both.
 */
class UuidKeysTest extends TestCase
{
    private function table(): string
    {
        return (string) config('filament-image-annotations.table', 'image_annotations');
    }

    /**
     * @return array{v: int, items: list<array<string, mixed>>}
     */
    private function layer(): array
    {
        return ['v' => 1, 'items' => [['id' => 'r1', 'type' => 'rect', 'pts' => [[0.1, 0.1], [0.4, 0.4]], 'color' => 'red', 'width' => 4]]];
    }

    public function test_the_columns_fit_string_keys(): void
    {
        $this->assertContains(Schema::getColumnType($this->table(), 'annotatable_id'), ['varchar', 'string']);

        $userType = Schema::getColumnType($this->table(), 'user_id');

        if (User::usesUuidKeys()) {
            $this->assertIsString(User::factory()->create()->getKey());
            $this->assertNotContains($userType, ['integer', 'bigint', 'int', 'int8']);
        } else {
            $this->assertIsInt(User::factory()->create()->getKey());
            $this->assertContains($userType, ['integer', 'bigint', 'int', 'int8']);
        }
    }

    public function test_a_record_with_a_uuid_key_is_annotated(): void
    {
        $user = User::factory()->create();
        $photo = Photo::create(['path' => 'photos/a.png']);
        $source = new ModelPathImageSource($photo, 'photos/a.png', 'public');

        $row = ImageAnnotations::store()->save($source, $user, $this->layer());

        $this->assertSame($photo->getKey(), $row->fresh()?->annotatable_id);
        $this->assertTrue($row->fresh()?->annotatable?->is($photo));
        $this->assertTrue(Keys::same($user->getKey(), $row->fresh()?->user_id));
        $this->assertTrue($row->fresh()?->user?->is($user));
        $this->assertCount(1, ImageAnnotations::store()->shapes($source, $user)['items']);
        $this->assertSame([$row->getKey()], $photo->imageAnnotations()->pluck('id')->all());

        // Another UUID record sees nothing of it.
        $other = Photo::create(['path' => 'photos/a.png']);
        $this->assertSame([], ImageAnnotations::store()->shapes(new ModelPathImageSource($other, 'photos/a.png', 'public'), $user)['items']);

        $photo->delete();
        $this->assertSame(0, ImageAnnotation::query()->count());
    }

    public function test_an_integer_record_key_still_reads_back_as_an_int(): void
    {
        $user = User::factory()->create();
        $post = Post::create(['user_id' => $user->getKey(), 'photo' => 'posts/a.png']);

        $row = ImageAnnotations::store()->save(new ModelPathImageSource($post, 'posts/a.png', 'public'), $user, $this->layer());

        $this->assertSame($post->getKey(), $row->fresh()?->annotatable_id);
        $this->assertIsInt($row->fresh()?->annotatable_id);
        $this->assertSame($user->getKey(), $row->fresh()?->user_id);
    }

    public function test_keys(): void
    {
        $this->assertSame(42, Keys::normalize('42'));
        $this->assertSame(42, Keys::normalize(42));
        $this->assertSame(0, Keys::normalize('0'));
        $this->assertSame('000123', Keys::normalize('000123'));
        $this->assertSame(PHP_INT_MAX, Keys::normalize((string) PHP_INT_MAX));
        $this->assertSame('9223372036854775808', Keys::normalize('9223372036854775808'));
        $this->assertSame('01J9Z7Y8X6W5V4T3S2R1Q0P9N8', Keys::normalize('01J9Z7Y8X6W5V4T3S2R1Q0P9N8'));
        $this->assertNull(Keys::normalize(''));
        $this->assertNull(Keys::normalize(['x']));
        $this->assertNull(Keys::normalize(-5));
        $this->assertSame('-5', Keys::normalize('-5'));
        $this->assertSame(42, Keys::normalize(' 42 '));
        $this->assertTrue(Keys::same(42, '42'));
        $this->assertFalse(Keys::same(null, null));
        $this->assertSame('42', Keys::column(42));
    }

    public function test_model_aware_keys(): void
    {
        $int = new MigrationIntUser;
        $string = new MigrationStringUser;

        // A 19-digit key of an integer model.
        $this->assertSame(PHP_INT_MAX, Keys::forModel($int, (string) PHP_INT_MAX));
        $this->assertSame(42, Keys::forModel($int, '42'));
        $this->assertSame(42, Keys::forModel($int, 42));
        $this->assertNull(Keys::forModel($int, '000123'));
        $this->assertNull(Keys::forModel($int, '9223372036854775808'));
        $this->assertNull(Keys::forModel($int, 'abc'));
        $this->assertNull(Keys::forModel($int, ['x']));

        // A string key is never turned into an int.
        $this->assertSame('000123', Keys::forModel($string, '000123'));
        $this->assertSame('42', Keys::forModel($string, '42'));
        $this->assertSame('42', Keys::forModel($string, 42));
        $this->assertNull(Keys::forModel($string, str_repeat('a', 65)));
        $this->assertNull(Keys::forModel($string, new \stdClass));
        $this->assertSame('42', Keys::forModel(MigrationStringUser::class, '42'));

        // Trimmed; a negative number is no key of an integer model.
        $this->assertSame(42, Keys::forModel($int, ' 42 '));
        $this->assertNull(Keys::forModel($int, -5));
        $this->assertNull(Keys::forModel($int, '-5'));
        $this->assertSame('000123', Keys::forModel($string, ' 000123 '));

        // A HasUuids / HasUlids key takes only a UUID / ULID, in lower case (a hand-typed upper-case UUID matches what
        // PostgreSQL hands back; HasUlids writes lower case).
        $uuid = '0195f8a0-7a3b-7c1e-9f00-0123456789ab';
        $this->assertSame($uuid, Keys::forModel(new MigrationUuidUser, ' '.strtoupper($uuid).' '));
        $this->assertNull(Keys::forModel(new MigrationUuidUser, '42'));
        $this->assertNull(Keys::forModel(new MigrationUuidUser, 42));
        $this->assertNull(Keys::forModel(new MigrationUuidUser, '01J9Z7Y8X6W5V4T3S2R1Q0P9N8'));
        $this->assertSame('01j9z7y8x6w5v4t3s2r1q0p9n8', Keys::forModel(new MigrationUlidUser, '01J9Z7Y8X6W5V4T3S2R1Q0P9N8'));
        $this->assertNull(Keys::forModel(new MigrationUlidUser, $uuid));
    }

    public function test_the_user_key_type_follows_the_model(): void
    {
        $types = [];

        foreach ([MigrationIntUser::class => 'int', MigrationUuidUser::class => 'uuid', MigrationUlidUser::class => 'ulid', MigrationStringUser::class => 'string'] as $model => $expected) {
            config(['filament-image-annotations.user_model' => $model]);

            foreach (['create_image_annotations_table', 'change_keys_to_string_on_image_annotations_table'] as $stub) {
                $migration = include __DIR__.'/../../database/migrations/'.$stub.'.php.stub';
                /** @var Model|null $user */
                $user = (new ReflectionMethod($migration, 'userModel'))->invoke($migration);
                $column = (new ReflectionMethod($migration, 'userColumn'))->invoke($migration, new Blueprint(DB::connection(), 'x'), $user);
                $types[$stub][$expected] = [$column->get('type'), $column->get('length')];
            }
        }

        foreach ($types as $stub => $byModel) {
            $this->assertSame(['int' => ['bigInteger', null], 'uuid' => ['uuid', null], 'ulid' => ['char', 26], 'string' => ['string', 64]], $byModel, $stub);
        }
    }

    public function test_relations_bind_keys_of_the_host_model_type(): void
    {
        $user = User::factory()->create();
        $post = Post::create(['user_id' => $user->getKey(), 'photo' => 'posts/a.png']);
        $photo = Photo::create(['path' => 'photos/a.png']);
        ImageAnnotations::store()->save(new ModelPathImageSource($post, 'posts/a.png', 'public'), $user, $this->layer());
        ImageAnnotations::store()->save(new ModelPathImageSource($photo, 'photos/a.png', 'public'), $user, $this->layer());

        // Lazy: the integer key is bound as a string.
        $relation = $post->imageAnnotations();
        $this->assertSame([(string) $post->getKey()], array_values(array_filter($relation->getBindings(), static fn (mixed $value): bool => $value !== $post->getMorphClass())));
        $this->assertCount(1, $post->imageAnnotations);

        // Eager: whereIn with string bindings, not whereIntegerInRaw.
        DB::enableQueryLog();
        $posts = Post::query()->with('imageAnnotations')->get();
        $eager = collect(DB::getQueryLog())->last();
        DB::disableQueryLog();
        $this->assertCount(1, $posts->firstOrFail()->imageAnnotations);
        $this->assertContains((string) $post->getKey(), $eager['bindings']);
        $this->assertCount(1, Photo::query()->with('imageAnnotations')->firstOrFail()->imageAnnotations);
        $this->assertSame(1, Post::query()->withCount('imageAnnotations')->firstOrFail()->image_annotations_count);
        $this->assertSame(1, Photo::query()->whereHas('imageAnnotations')->count());

        // Back to the record and the user, lazy and eager.
        foreach (ImageAnnotation::query()->get() as $row) {
            $this->assertNotNull($row->annotatable);
            $this->assertTrue($row->user?->is($user));
        }

        $this->assertCount(2, ImageAnnotation::query()->with(['annotatable', 'user'])->get()->filter(fn (ImageAnnotation $row): bool => $row->annotatable !== null && $row->user !== null));

        // The inverse existence query, per host type.
        $this->assertSame(1, ImageAnnotation::query()->whereHasMorph('annotatable', [Post::class])->count());
        $this->assertSame(1, ImageAnnotation::query()->whereHasMorph('annotatable', [Photo::class], fn ($query) => $query->whereKey($photo->getKey()))->count());
        $this->assertSame(2, ImageAnnotation::query()->whereHas('user')->count());
    }

    public function test_inverse_existence_queries_compare_the_record_key_as_text_on_postgres(): void
    {
        // SQL only, nothing connects: PostgreSQL compares neither varchar with bigint nor varchar with uuid.
        config(['database.connections.pgsql_sql' => ['driver' => 'pgsql', 'host' => '127.0.0.1', 'database' => 'x', 'username' => 'x', 'password' => '', 'prefix' => '']]);
        $table = $this->table();

        foreach ([Post::class => 'posts', Photo::class => (new Photo)->getTable()] as $class => $hostTable) {
            $sql = ImageAnnotation::on('pgsql_sql')->whereHasMorph('annotatable', [$class])->toSql();
            $this->assertStringContainsString('cast("'.$table.'"."annotatable_id" as varchar) = cast("'.$hostTable.'"."id" as varchar)', $sql, $class);
        }

        // user_id is typed after the user model: compared as it is.
        $sql = ImageAnnotation::on('pgsql_sql')->whereHas('user')->toSql();
        $this->assertStringNotContainsString('cast(', $sql);
        $this->assertStringContainsString('"'.$table.'"."user_id" = ', $sql);

        // Other databases convert on their own.
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->assertStringNotContainsString('cast(', ImageAnnotation::query()->whereHasMorph('annotatable', [Post::class])->toSql());
        }
    }

    public function test_the_upgrade_migration_turns_an_old_table_into_string_keys(): void
    {
        config(['filament-image-annotations.table' => 'legacy_annotations', 'filament-image-annotations.user_model' => MigrationUuidUser::class]);

        // The table as 1.4 created it.
        Schema::create('legacy_annotations', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->morphs('annotatable');
            $table->string('key', 512)->nullable();
            $table->foreignId('user_id')->nullable();
            $table->json('shapes');
            $table->timestamps();
        });
        DB::table('legacy_annotations')->insert(['ulid' => 'u1', 'annotatable_type' => 'post', 'annotatable_id' => 42, 'shapes' => '{}']);

        $upgrade = include __DIR__.'/../../database/migrations/change_keys_to_string_on_image_annotations_table.php.stub';
        $upgrade->up();
        $upgrade->up();

        $this->assertContains(Schema::getColumnType('legacy_annotations', 'annotatable_id'), ['varchar', 'string']);
        $this->assertNotContains(Schema::getColumnType('legacy_annotations', 'user_id'), ['integer', 'bigint', 'int', 'int8']);
        $this->assertSame(['annotatable_type', 'annotatable_id'], array_values(array_filter(
            array_map(fn (array $index): array => $index['columns'], Schema::getIndexes('legacy_annotations')),
            fn (array $columns): bool => $columns === ['annotatable_type', 'annotatable_id'],
        ))[0] ?? null);
        $this->assertSame(42, ImageAnnotation::query()->firstOrFail()->annotatable_id);
    }

    public function test_the_upgrade_migration_retypes_a_user_column_holding_integers_for_uuid_users(): void
    {
        config(['filament-image-annotations.table' => 'legacy_annotations', 'filament-image-annotations.user_model' => MigrationUuidUser::class]);

        Schema::create('legacy_annotations', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->morphs('annotatable');
            $table->string('key', 512)->nullable();
            $table->foreignId('user_id')->nullable();
            $table->json('shapes');
            $table->timestamps();
        });

        // Integers of the old int cast (0 included); MariaDB and PostgreSQL clear them on the way to uuid.
        foreach ([0, 5, null] as $i => $userId) {
            DB::table('legacy_annotations')->insert(['ulid' => 'u'.$i, 'annotatable_type' => 'post', 'annotatable_id' => 42 + $i, 'user_id' => $userId, 'shapes' => '{}']);
        }

        $upgrade = include __DIR__.'/../../database/migrations/change_keys_to_string_on_image_annotations_table.php.stub';
        $upgrade->up();
        $upgrade->up();

        $this->assertNotContains(Schema::getColumnType('legacy_annotations', 'user_id'), ['integer', 'bigint', 'int', 'int8']);
        $this->assertSame(3, DB::table('legacy_annotations')->count());
        $uuid = '0198f3a2-7c1e-7d3a-9b2e-5f4a6c8d1e02';
        DB::table('legacy_annotations')->where('ulid', 'u0')->update(['user_id' => $uuid]);
        $this->assertSame($uuid, ImageAnnotation::query()->where('ulid', 'u0')->firstOrFail()->user_id);
    }

    public function test_the_upgrade_migration_recognises_mariadb_by_driver_and_by_server_version(): void
    {
        $migration = include __DIR__.'/../../database/migrations/change_keys_to_string_on_image_annotations_table.php.stub';
        $isMaria = new ReflectionMethod($migration, 'isMaria');
        $server = function (string $version): \PDO {
            $pdo = $this->createStub(\PDO::class);
            $pdo->method('getAttribute')->willReturn($version);

            return $pdo;
        };
        $previous = DB::getDefaultConnection();

        try {
            foreach ([
                [new \Illuminate\Database\MariaDbConnection($server('11.4.13-MariaDB')), true],
                [new \Illuminate\Database\MySqlConnection($server('5.5.5-11.4.13-MariaDB-ubu2404')), true],
                [new \Illuminate\Database\MySqlConnection($server('8.4.7')), false],
                [new \Illuminate\Database\SQLiteConnection($server('3.46.1')), false],
            ] as $i => [$connection, $expected]) {
                DB::extend('maria_probe_'.$i, static fn () => $connection);
                config(['database.connections.maria_probe_'.$i => ['driver' => 'maria_probe_'.$i]]);
                DB::setDefaultConnection('maria_probe_'.$i);
                $this->assertSame($expected, $isMaria->invoke($migration), get_class($connection));
            }
        } finally {
            DB::setDefaultConnection($previous);
        }
    }

    public function test_the_upgrade_migration_keeps_an_integer_user_column_for_integer_users(): void
    {
        config(['filament-image-annotations.table' => 'legacy_annotations', 'filament-image-annotations.user_model' => MigrationIntUser::class]);

        Schema::create('legacy_annotations', function (Blueprint $table): void {
            $table->id();
            $table->morphs('annotatable');
            $table->foreignId('user_id')->nullable();
        });

        (include __DIR__.'/../../database/migrations/change_keys_to_string_on_image_annotations_table.php.stub')->up();

        $this->assertContains(Schema::getColumnType('legacy_annotations', 'annotatable_id'), ['varchar', 'string']);
        $this->assertContains(Schema::getColumnType('legacy_annotations', 'user_id'), ['integer', 'bigint', 'int', 'int8']);
    }
}

class MigrationIntUser extends Model
{
    protected $table = 'staff_members';
}

class MigrationUuidUser extends Model
{
    use HasUuids;
}

class MigrationUlidUser extends Model
{
    use HasUlids;
}

/**
 * A string key that is neither a UUID nor a ULID.
 */
class MigrationStringUser extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';
}
