<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('study_intakes', function (Blueprint $table): void {
            $table->string('template', 16)->default('legacy');
            $table->timestamp('sent_at')->nullable();
            $table->string('sent_to')->nullable();
            $table->timestamp('draft_saved_at')->nullable();
            $table->mediumText('draft_answers')->nullable();
            $table->unsignedInteger('revision')->default(0);
            $table->unique(['application_id', 'client_id', 'template'], 'study_intakes_application_client_template_unique');
        });
        Schema::table('study_intakes', function (Blueprint $table): void {
            $table->dropUnique(['application_id']);
            $table->mediumText('answers')->nullable()->change();
        });
        DB::table('study_intakes')->update(['sent_at' => DB::raw('created_at')]);

        Schema::create('study_intake_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('study_intake_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->mediumText('answers');
            $table->string('source', 16);
            $table->timestamp('created_at');
            $table->unique(['study_intake_id', 'version']);
        });
        DB::table('study_intakes')->whereNotNull('answers')->chunkById(100, function ($rows): void {
            foreach ($rows as $row) {
                DB::table('study_intake_versions')->insert([
                    'study_intake_id' => $row->id, 'version' => 1, 'answers' => $row->answers,
                    'source' => 'legacy', 'created_at' => $row->submitted_at ?? $row->updated_at ?? now(),
                ]);
                DB::table('study_intakes')->where('id', $row->id)->update(['revision' => 1]);
            }
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Rolling back Study Forms would discard form history and additional forms.');
    }
};
