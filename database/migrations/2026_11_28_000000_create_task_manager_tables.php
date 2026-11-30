<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['users', 'todos', 'habits', 'habit_logs'];

    public function up(): void
    {
        // A database already migrated by Alembic can be used in place.
        $existing = array_filter(self::TABLES, fn ($table) => Schema::hasTable($table));
        if ($existing === self::TABLES && Schema::hasTable('alembic_version')) {
            return;
        }
        if ($existing) {
            throw new RuntimeException('The database contains task manager tables without a complete Alembic schema.');
        }

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->text('username')->unique();
            $table->text('email')->unique();
            $table->text('password');
            $table->timestamps(6);
        });

        Schema::create('todos', function (Blueprint $table) {
            $table->increments('id');
            $table->text('title');
            $table->text('description');
            $table->enum('state', ['draft', 'todo', 'doing', 'done', 'trash']);
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->enum('recurrence', ['none', 'daily', 'weekly', 'monthly'])->default('none');
            $table->json('recurrence_days')->nullable();
            $table->dateTime('due_date', 6)->nullable();
            $table->timestamps(6);
        });

        Schema::create('habits', function (Blueprint $table) {
            $table->increments('id');
            $table->text('title');
            $table->text('description')->default('');
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->enum('recurrence', ['none', 'daily', 'weekly', 'monthly'])->default('daily');
            $table->json('recurrence_days')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps(6);
        });

        Schema::create('habit_logs', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('habit_id');
            $table->foreign('habit_id')->references('id')->on('habits')->cascadeOnDelete();
            $table->date('date');
            $table->text('status')->default('done');
            $table->text('notes')->nullable();
            $table->timestamps(6);
            $table->unique(['habit_id', 'date']);
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('alembic_version')) {
            throw new RuntimeException('Rollback would delete tables managed by Alembic.');
        }
        foreach (array_reverse(self::TABLES) as $table) {
            Schema::dropIfExists($table);
        }
    }
};
