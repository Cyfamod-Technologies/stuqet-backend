<?php

namespace App\Console\Commands;

use App\Models\Area;
use App\Models\City;
use App\Models\Country;
use App\Models\State;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportLocations extends Command
{
    protected $signature = 'locations:import {csv : Approved UTF-8 CSV with country,state,city,area columns} {--activate : Activate imported locations, including existing ones}';
    protected $description = 'Import approved location reference data without duplicates; existing activation and costs are preserved unless --activate is used';

    public function handle(): int
    {
        $path = $this->argument('csv');
        if (!is_file($path) || !is_readable($path)) { $this->error('CSV file is not readable.'); return self::FAILURE; }
        $handle = fopen($path, 'r');
        try {
            $header = fgetcsv($handle, 0, ',', '"', '');
            if (!$header || array_diff(['country', 'state', 'city', 'area'], $header)) throw new \RuntimeException('Required headers: country,state,city,area.');
            $count = DB::transaction(function () use ($handle, $header) {
                $count = 0;
                while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                    if ($row === [null]) continue;
                    if (count($row) !== count($header)) throw new \RuntimeException('Invalid column count on row '.($count + 2));
                    $data = array_map('trim', array_combine($header, $row));
                    if (!$data['country'] || !$data['state']) throw new \RuntimeException('Country and state are required.');
                    $country = Country::whereRaw('LOWER(name) = ?', [mb_strtolower($data['country'])])->firstOrFail();
                    if ($this->option('activate')) { $country->status = 1; $country->save(); }
                    $state = $this->location(State::class, ['country_id' => $country->id], $data['state']);
                    if ($data['city']) {
                        $city = $this->location(City::class, ['country_id' => $country->id, 'state_id' => $state->id], $data['city']);
                        if ($data['area']) $this->location(Area::class, ['city_id' => $city->id], $data['area']);
                    } elseif ($data['area']) throw new \RuntimeException('Area requires a city.');
                    $count++;
                }
                return $count;
            });
            $this->info('Imported '.$count.' location rows.');
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error($e->getMessage()); return self::FAILURE;
        } finally { fclose($handle); }
    }

    private function location(string $class, array $parent, string $name)
    {
        $model = $class::where($parent)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
        if (!$model) {
            $model = new $class;
            $model->forceFill($parent + ['name' => $name, 'status' => (int) $this->option('activate')]);
            if ($class !== State::class) $model->cost = 0;
        } elseif ($this->option('activate')) $model->status = 1;
        $model->save();
        return $model;
    }
}
