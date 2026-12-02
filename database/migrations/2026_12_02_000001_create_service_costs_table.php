<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_costs', function (Blueprint $table): void {
            $table->id();
            $table->string('group', 20);
            $table->string('key', 20)->nullable()->unique();
            $table->string('name', 150);
            $table->unsignedBigInteger('amount_cents')->nullable();
            $table->boolean('description_required')->default(false);
            $table->timestamps();
        });

        foreach ([
            ['psc', 'consultation', 'Consultation', 11000, false],
            ['psc', 'gsr', 'Genuine student requirement (GSR)', 15000, false],
            ['psc', 'translation', 'Translation', 700, false],
            ['third-party', null, 'Police clearance certificate', null, false],
            ['third-party', null, 'Skills assessment', null, true],
            ['third-party', null, 'Health examination', null, true],
            ['third-party', null, 'English test', null, true],
            ['third-party', null, 'Other third-party cost', null, true],
        ] as [$group, $key, $name, $amount, $required]) {
            DB::table('service_costs')->insert([
                'group' => $group, 'key' => $key, 'name' => $name,
                'amount_cents' => $amount, 'description_required' => $required,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('service_costs');
    }
};
