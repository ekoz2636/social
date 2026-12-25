<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class Init extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('first_name');
            $table->string('last_name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('avatar');
            $table->date('date_of_birth')->nullable();
            $table->text('about')->nullable();
            $table->unsignedSmallInteger('visibility_mode');
            $table->dateTime('deleted_at')->nullable();
            $table->rememberToken();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
        });

        Schema::create('dialogs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('owner_id');
            $table->unsignedBigInteger('partner_id');
            $table->unsignedBigInteger('partner_dialog_id')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->foreign('owner_id')
                ->references('id')
                ->on('users');
            $table->foreign('partner_id')
                ->references('id')
                ->on('users');
            $table->foreign('partner_dialog_id')
                ->references('id')
                ->on('dialogs')
                ->onDelete('SET NULL');

            // PostgreSQL does not index foreign keys automatically (owner_id is covered by the unique index)
            $table->unique(['owner_id', 'partner_id']);
            $table->index('partner_id');
            $table->index('partner_dialog_id');
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('dialog_id');
            $table->unsignedBigInteger('owner_id');
            $table->unsignedBigInteger('partner_id');
            $table->boolean('type');
            $table->longText('text');
            $table->dateTime('read_at')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->foreign('owner_id')
                ->references('id')
                ->on('users');
            $table->foreign('partner_id')
                ->references('id')
                ->on('users');
            $table->foreign('dialog_id')
                ->references('id')
                ->on('dialogs');

            // PostgreSQL does not index foreign keys automatically
            $table->index('dialog_id');
            $table->index('owner_id');
            $table->index('partner_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
        Schema::dropIfExists('dialogs');
        Schema::dropIfExists('users');
    }
}
