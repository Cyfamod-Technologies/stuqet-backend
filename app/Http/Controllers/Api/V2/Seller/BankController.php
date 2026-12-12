<?php
namespace App\Http\Controllers\Api\V2\Seller;

use App\Services\SellerBankAccount;
use Illuminate\Http\Request;

class BankController extends Controller
{
    public function index(SellerBankAccount $bank)
    {
        return response()->json(['data' => $bank->banks()]);
    }
    public function resolve(Request $request, SellerBankAccount $bank)
    {
        $input = $request->validate(['bank_code' => 'required|string|regex:/^[0-9]{3,10}$/', 'account_number' => 'required|string|digits:10']);
        return response()->json(['result' => true, 'data' => $bank->resolve($input['bank_code'], $input['account_number'])]);
    }
}
