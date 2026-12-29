<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('startup_options', function (Blueprint $table): void {
            $table->unsignedInteger('id')->primary();
            $table->text('value');
        });
        DB::table('startup_options')->insert(['id' => 1, 'value' => '{}']);

        // What is written here, one row for a server that was changed here.
        Schema::create('startup_servers', function (Blueprint $table): void {
            $table->unsignedInteger('server_id')->primary();
            // The command with the names of own variables, null when it has none.
            $table->text('template')->nullable();
            // What we put into the panel. Something else there: somebody changed it.
            $table->text('written')->nullable();
            // The command of the egg at that time, to see when an administrator changed it.
            $table->text('original')->nullable();
        });
        Schema::create('startup_variables', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('server_id');
            $table->string('name', 60);
            $table->text('value');
            $table->boolean('secret')->default(false);
            $table->unsignedBigInteger('at');
            $table->unique(['server_id', 'name']);
        });
        Schema::create('startup_presets', function (Blueprint $table): void {
            $table->id();
            // null: made by an administrator, for everybody.
            $table->unsignedInteger('user_id')->nullable()->index();
            $table->unsignedInteger('egg_id')->nullable()->index();
            $table->string('family', 20);
            $table->string('name', 60);
            $table->string('about', 300)->nullable();
            $table->text('pieces');
            $table->unsignedBigInteger('at');
        });
        Schema::create('startup_rules', function (Blueprint $table): void {
            // 0: for all eggs that have none of their own.
            $table->unsignedInteger('egg_id')->primary();
            $table->text('value');
        });
        Schema::create('startup_history', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('server_id')->index();
            $table->unsignedInteger('egg_id')->nullable();
            $table->unsignedInteger('user_id')->nullable();
            $table->string('user', 191)->nullable();
            $table->string('what', 20);
            $table->text('command')->nullable();
            $table->string('image', 191)->nullable();
            $table->text('facts');
            $table->unsignedBigInteger('at')->index();
        });
        Schema::create('startup_trials', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('server_id')->index();
            $table->unsignedInteger('user_id');
            $table->string('user', 191);
            $table->string('phase', 10)->index();
            $table->string('result', 10)->nullable();
            $table->string('why', 20)->nullable();
            $table->boolean('was_on');
            $table->unsignedInteger('minutes');
            $table->text('command');
            $table->text('before');
            $table->text('written')->nullable();
            $table->string('image', 191)->nullable();
            $table->string('image_before', 191)->nullable();
            $table->text('log')->nullable();
            $table->string('said', 20)->nullable();
            $table->unsignedInteger('took')->nullable();
            foreach (['asked', 'looked', 'seen'] as $time) {
                $table->unsignedBigInteger("{$time}_at");
            }
            foreach (['began', 'up', 'off', 'back', 'killed', 'ended'] as $time) {
                $table->unsignedBigInteger("{$time}_at")->nullable();
            }
        });
    }

    public function down(): void
    {
        foreach (['trials', 'history', 'rules', 'presets', 'variables', 'servers', 'options'] as $table) {
            Schema::dropIfExists("startup_$table");
        }
    }
};
