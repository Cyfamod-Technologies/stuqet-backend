<?php
namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class SellerBankAccount
{
    private function client()
    {
        abort_unless(config('paystack.secretKey'), 503, 'Bank verification is not configured.');
        return Http::withToken(config('paystack.secretKey'))->acceptJson()->timeout(15);
    }

    public function banks(): array
    {
        return Cache::remember('paystack:nigeria:banks:v1', 21600, function () {
            $banks = collect();
            for ($page = 1; $page <= 20; $page++) {
                $response = $this->client()->get('https://api.paystack.co/bank', ['country' => 'nigeria', 'perPage' => 100, 'page' => $page, 'use_cursor' => false]);
                abort_unless($response->successful() && $response->json('status') === true, 502, 'Could not load banks.');
                $rows = $response->json('data', []); $banks = $banks->concat($rows);
                if (count($rows) < 100) return $banks->filter(fn ($bank) => ($bank['active'] ?? true) && !empty($bank['code']))->map(fn ($bank) => ['name' => $bank['name'], 'code' => (string) $bank['code']])->unique('code')->values()->all();
            }
            abort(502, 'The bank directory could not be fully loaded.');
        });
    }

    public function resolve(string $code, string $number): array
    {
        $response = $this->client()->get('https://api.paystack.co/bank/resolve', ['bank_code' => $code, 'account_number' => $number]);
        if (!$response->successful() || $response->json('status') !== true || !$response->json('data.account_name')) {
            throw ValidationException::withMessages(['account_number' => 'The bank account could not be verified.']);
        }
        return ['account_name' => $response->json('data.account_name'), 'account_number' => $number, 'bank_code' => $code];
    }
}
