<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_agreements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('application_id')->constrained()->restrictOnDelete();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_agreement_template_version_id')->constrained(
                'service_agreement_template_versions', 'id', 'agreement_template_version_fk'
            )->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedTinyInteger('stage')->default(1);
            $table->string('status', 20)->default('Draft');
            $table->longText('draft');
            $table->timestamps();
            $table->unique(['application_id', 'version']);
        });
        Schema::create('service_agreement_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_agreement_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 30);
            $table->string('detail')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_agreement_events');
        Schema::dropIfExists('service_agreements');
    }
};
