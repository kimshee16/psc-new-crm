<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_agreements', function (Blueprint $table): void {
            $table->string('envelope_id', 36)->nullable()->unique();
            $table->longText('delivery')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('service_agreements', function (Blueprint $table): void {
            $table->dropUnique(['envelope_id']);
            $table->dropColumn(['envelope_id', 'delivery']);
        });
    }
};
