<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_fee_settings', function (Blueprint $table): void {
            $table->id();
            $table->json('fees')->nullable();
            $table->unsignedInteger('version')->default(0);
        });
        DB::table('agent_fee_settings')->insert(['id' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_fee_settings');
    }
};
