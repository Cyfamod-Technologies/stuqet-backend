<?php

namespace Database\Seeders;

use App\Models\Country;
use App\Models\State;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class NigeriaStatesSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $country = Country::whereRaw('LOWER(name) = ?', ['nigeria'])->firstOrFail();
            $country->status = 1; $country->save();
            foreach (['Abia', 'Adamawa', 'Akwa Ibom', 'Anambra', 'Bauchi', 'Bayelsa', 'Benue', 'Borno',
                'Cross River', 'Delta', 'Ebonyi', 'Edo', 'Ekiti', 'Enugu', 'Gombe', 'Imo', 'Jigawa',
                'Kaduna', 'Kano', 'Katsina', 'Kebbi', 'Kogi', 'Kwara', 'Lagos', 'Nasarawa', 'Niger',
                'Ogun', 'Ondo', 'Osun', 'Oyo', 'Plateau', 'Rivers', 'Sokoto', 'Taraba', 'Yobe', 'Zamfara'] as $name) {
                $state = State::where('country_id', $country->id)->whereRaw('LOWER(name) = ?', [strtolower($name)])->first() ?? new State;
                $state->forceFill(['country_id' => $country->id, 'name' => $name, 'status' => 1])->save();
            }
            // Match the existing FCT label instead of introducing a parallel state.
            $fct = State::where('country_id', $country->id)->where(function ($q) {
                $q->whereRaw('LOWER(name) IN (?, ?, ?, ?)', ['fct', 'abuja', 'abuja federal capital territory', 'federal capital territory']);
            })->first() ?? new State;
            $fct->forceFill(['country_id' => $country->id, 'name' => $fct->name ?: 'Federal Capital Territory', 'status' => 1])->save();
        });
    }
}
