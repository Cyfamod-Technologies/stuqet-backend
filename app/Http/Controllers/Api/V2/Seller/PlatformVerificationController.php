<?php
namespace App\Http\Controllers\Api\V2\Seller;

use App\Services\SellerPlatformVerification;
use Illuminate\Http\Request;

class PlatformVerificationController extends Controller
{
    private function input(Request $request): void
    {
        $request->validate(['verification_token' => 'required|string|size:64', 'platform' => 'required|in:stuqet,stufood']);
    }
    public function status(Request $request, SellerPlatformVerification $service)
    {
        $this->input($request);
        return $service->handle($request->verification_token, $request->platform, 'status');
    }
    public function confirm(Request $request, SellerPlatformVerification $service)
    {
        $this->input($request); $request->validate(['code' => 'required|digits:6']);
        return $service->handle($request->verification_token, $request->platform, 'confirm', $request->code);
    }
    public function resend(Request $request, SellerPlatformVerification $service)
    {
        $this->input($request);
        return $service->handle($request->verification_token, $request->platform, 'resend');
    }
    public function onboardingComplete(Request $request, SellerPlatformVerification $service)
    {
        return $service->complete($request->user(), $request);
    }
    public function onboardingStatus(Request $request, SellerPlatformVerification $service)
    {
        return response()->json($service->status($request->user()));
    }
}
