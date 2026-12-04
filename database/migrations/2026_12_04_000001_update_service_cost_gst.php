<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_costs', function (Blueprint $table): void {
            $table->boolean('gst_enabled')->default(false);
        });

        DB::table('service_costs')->where('key', 'translation')->update(['group' => 'third-party']);
    }

    public function down(): void
    {
        DB::table('service_costs')->where('key', 'translation')->update(['group' => 'psc']);

        Schema::table('service_costs', function (Blueprint $table): void {
            $table->dropColumn('gst_enabled');
        });
    }
};
