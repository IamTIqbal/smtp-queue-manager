<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('smtp_providers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('driver')->default('smtp'); // smtp, ses, mailgun, azure, sendgrid
            $table->string('host')->nullable();
            $table->unsignedSmallInteger('port')->default(587);
            $table->string('encryption')->default('tls'); // tls, ssl, none
            $table->string('username')->nullable();
            $table->text('password')->nullable(); // encrypted
            $table->string('from_address');
            $table->string('from_name');
            $table->json('settings')->nullable(); // driver-specific: region, api_key, etc.
            $table->unsignedInteger('daily_limit')->default(0); // 0 = unlimited
            $table->unsignedInteger('sent_today')->default(0);
            $table->date('sent_today_date')->nullable();
            $table->unsignedInteger('priority')->default(10); // lower = higher priority
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('last_failed_at')->nullable();
            $table->unsignedSmallInteger('consecutive_failures')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'is_active', 'priority']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('smtp_providers');
    }
};
