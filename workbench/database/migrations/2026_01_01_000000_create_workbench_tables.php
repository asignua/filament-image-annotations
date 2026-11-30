<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Workbench\App\Models\User;

return new class extends Migration
{
    public function up(): void
    {
        // `testbench serve` ships its own users table (and the tests do not).
        if (Schema::hasTable('users')) {
            Schema::drop('users');
        }

        // FILAMENT_IMAGE_ANNOTATIONS_TEST_USER_KEY=uuid: users keyed by a UUID (the suite runs both ways).
        $uuid = User::usesUuidKeys();

        Schema::create('users', function (Blueprint $table) use ($uuid): void {
            $uuid ? $table->uuid('id')->primary() : $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('posts', function (Blueprint $table): void {
            $table->id();
            $table->foreignIdFor(User::class, 'user_id')->nullable();
            $table->string('title')->nullable();
            $table->string('photo')->nullable();
            $table->timestamps();
        });

        Schema::create('notes', function (Blueprint $table): void {
            $table->id();
            $table->string('photo')->nullable();
            $table->string('image')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        // A record with a UUID key and an image path in a column.
        Schema::create('photos', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('path')->nullable();
            $table->timestamps();
        });
    }
};
