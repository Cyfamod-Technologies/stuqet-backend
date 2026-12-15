<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LocationImportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'location_import_test', 'database.connections.location_import_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        foreach (['countries', 'states', 'cities', 'areas'] as $name) Schema::create($name, function (Blueprint $t) use ($name) {
            $t->id(); $t->string('name'); $t->integer('status')->default(0); $t->timestamps();
            if (in_array($name, ['states', 'cities'])) $t->integer('country_id');
            if ($name === 'cities') $t->integer('state_id');
            if ($name === 'areas') $t->integer('city_id');
            if (in_array($name, ['cities', 'areas'])) $t->decimal('cost')->default(0);
        });
        DB::table('countries')->insert(['name' => 'Nigeria']);
    }

    public function test_import_reuses_scoped_names_and_activates_only_when_requested(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'locations-');
        file_put_contents($path, "country,state,city,area\nNigeria,Lagos,Ikeja,Campus Gate\nNigeria,Lagos,Ikeja,Campus Gate\n");
        try {
            $this->artisan('locations:import', ['csv' => $path])->assertSuccessful();
            $this->assertSame(1, DB::table('cities')->count());
            $this->assertSame(0, (int) DB::table('cities')->value('status'));
            $this->artisan('locations:import', ['csv' => $path, '--activate' => true])->assertSuccessful();
            $this->assertSame(1, DB::table('areas')->count());
            $this->assertSame(1, (int) DB::table('areas')->value('status'));
            $this->assertSame(1, (int) DB::table('countries')->value('status'));
        } finally { unlink($path); }
    }

    public function test_invalid_import_rolls_back_all_location_rows(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'locations-');
        file_put_contents($path, "country,state,city,area\nNigeria,Lagos,Ikeja,Gate\nUnknown,Lagos,Ikeja,Other Gate\n");
        try {
            $this->artisan('locations:import', ['csv' => $path])->assertFailed();
            $this->assertSame(0, DB::table('states')->count());
        } finally { unlink($path); }
    }

    public function test_nigerian_states_seed_preserves_existing_fct_and_is_repeatable(): void
    {
        DB::table('states')->insert(['country_id' => 1, 'name' => 'Abuja']);
        $this->seed(\Database\Seeders\NigeriaStatesSeeder::class);
        $this->seed(\Database\Seeders\NigeriaStatesSeeder::class);
        $this->assertSame(37, DB::table('states')->count());
        $this->assertSame(37, DB::table('states')->where('status', 1)->count());
        $this->assertSame(1, DB::table('states')->where('name', 'Abuja')->count());
    }
}
