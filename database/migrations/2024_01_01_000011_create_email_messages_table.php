<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_messages', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('smtp_provider_id')->nullable()->constrained()->nullOnDelete();

            // Envelope
            $table->json('to');   // [['email' => '', 'name' => ''], ...]
            $table->json('cc')->nullable();
            $table->json('bcc')->nullable();
            $table->string('reply_to')->nullable();
            $table->string('from_address')->nullable(); // override provider default
            $table->string('from_name')->nullable();
            $table->string('subject');

            // Body
            $table->longText('html_body')->nullable();
            $table->longText('text_body')->nullable();

            // Metadata
            $table->json('headers')->nullable();
            $table->json('tags')->nullable();
            $table->json('metadata')->nullable(); // arbitrary key/value from API caller
            $table->string('external_id')->nullable()->index(); // caller's reference ID

            // Queue control
            $table->string('status')->default('queued');
            // queued | processing | sent | failed | cancelled
            $table->unsignedTinyInteger('priority')->default(3); // 1=urgent 3=normal 5=bulk
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('max_attempts')->default(3);
            $table->timestamp('scheduled_at')->nullable(); // delayed send
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamp('next_retry_at')->nullable();
            $table->text('last_error')->nullable();

            // Tracking
            $table->boolean('track_opens')->default(true);
            $table->boolean('track_clicks')->default(true);
            $table->string('message_id')->nullable(); // SMTP Message-ID header returned
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'status', 'scheduled_at']);
            $table->index(['status', 'next_retry_at']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_messages');
    }
};
