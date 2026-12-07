<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_agreement_settings', function (Blueprint $table): void {
            $table->id();
            $table->json('preferences')->nullable();
            $table->text('bank_account')->nullable();
            $table->string('guide_path')->nullable();
            $table->string('guide_name')->nullable();
            $table->timestamps();
        });
        DB::table('service_agreement_settings')->insert(['id' => 1]);

        Schema::create('service_agreement_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->string('category', 32);
            $table->foreignId('application_workflow_id')->nullable()->constrained()->restrictOnDelete();
            $table->boolean('is_default');
            $table->unsignedInteger('version');
            $table->timestamps();
            $table->index(['category', 'application_workflow_id', 'is_default'], 'agreement_template_lookup');
        });

        Schema::create('service_agreement_template_versions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('service_agreement_template_id');
            $table->foreign('service_agreement_template_id', 'agreement_version_template_fk')
                ->references('id')->on('service_agreement_templates')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->json('content');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['service_agreement_template_id', 'version'], 'agreement_template_version_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_agreement_template_versions');
        Schema::dropIfExists('service_agreement_templates');
        Schema::dropIfExists('service_agreement_settings');
    }
};
