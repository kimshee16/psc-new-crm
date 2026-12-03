<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('record_emails', function (Blueprint $table): void {
            $table->id();
            $table->string('record_type', 20);
            $table->unsignedBigInteger('record_id');
            $table->uuid('submission_id')->unique();
            $table->unsignedBigInteger('sender_user_id');
            $table->string('sender_address');
            $table->text('recipients');
            $table->string('subject');
            $table->unsignedTinyInteger('attachment_count');
            $table->string('status', 12);
            $table->timestamp('created_at');
            $table->timestamp('sent_at')->nullable();
            $table->index(['record_type', 'record_id', 'status', 'sent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('record_emails');
    }
};
