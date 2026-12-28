<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CreateQueueMessagesTable extends Migration
{
    public function up(): void
    {
        Schema::create('queue_messages', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('queue');
            $table->longText('body');
            $table->string('body_hash', 64);
            $table->string('status', 20);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->dateTime('available_at');
            $table->text('last_error')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
        });

        // Blueprint cannot build a partial index
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX queue_messages_queue_body_hash_unique ON queue_messages (queue, body_hash)
            WHERE status IN ('available', 'in_progress', 'attempted')
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('queue_messages');
    }
}
