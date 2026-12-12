<?php

namespace App\Http\Controllers\Api\V2;

use App\Models\City;
use App\Models\Country;
use App\Http\Resources\V2\AddressCollection;
use App\Models\Address;
use App\Http\Resources\V2\CitiesCollection;
use App\Http\Resources\V2\CountriesCollection;
use App\Models\Order;
use App\Models\Upload;
use App\Models\User;
use App\Models\Wishlist;
use Illuminate\Http\Request;
use App\Models\Cart;
use Hash;
use Illuminate\Support\Facades\File;
use Storage;

class ProfileController extends Controller
{
    public function counters()
    {
        return response()->json([
            'cart_item_count' => Cart::where('user_id', auth()->user()->id)->count(),
            'wishlist_item_count' => Wishlist::where('user_id', auth()->user()->id)->count(),
            'order_count' => Order::where('user_id', auth()->user()->id)->count(),
            'unread_notifications' => auth()->user()->unreadNotifications()->count(),
        ]);
    }

    public function update(Request $request)
    {
        $user = User::find(auth()->user()->id);
        if(!$user){
            return response()->json([
                'result' => false,
                'message' => translate("User not found.")
            ]);
        }

        $input = $request->validate([
            'school_id' => ['sometimes', 'nullable', \Illuminate\Validation\Rule::exists('schools', 'id')->where('is_active', 1)],
            'interests' => 'sometimes|array|max:30', 'interests.*' => 'integer|exists:categories,id',
            'name' => 'sometimes|required|string|max:255',
            'phone' => 'sometimes|required|string|max:32',
            'current_password' => 'required_with:password|string',
            'password' => 'sometimes|required|string|min:8|confirmed',
        ]);
        if (isset($input['password']) && !Hash::check($input['current_password'], $user->password)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['current_password' => 'Your current password is incorrect.']);
        }
        foreach (['name', 'phone'] as $field) if (isset($input[$field])) $user->$field = $input[$field];
        if (isset($input['password'])) {
            $user->password = Hash::make($input['password']);
            $user->tokens()->where('id', '!=', auth()->user()->currentAccessToken()?->id ?? 0)->delete();
        }
        if (array_key_exists('school_id', $input)) $user->school_id = $input['school_id'];
        if (isset($input['interests'])) $user->food_interests = array_values(array_unique($input['interests']));
        $user->save();

        return response()->json([
            'result' => true,
            'message' => translate("Profile information updated")
        ]);
    }

    public function update_device_token(Request $request)
    {
        $user = User::find(auth()->user()->id);
        if(!$user){
            return response()->json([
                'result' => false,
                'message' => translate("User not found.")
            ]);
        }

        $user->device_token = $request->device_token;


        $user->save();

        return response()->json([
            'result' => true,
            'message' => translate("device token updated")
        ]);
    }

    public function updateImage(Request $request)
    {
        return $this->storeBase64Image($request, true);
    }

    public function imageUpload(Request $request)
    {
        return $this->storeBase64Image($request, false);
    }

    private function storeBase64Image(Request $request, bool $avatar)
    {
        $request->validate(['image' => 'required|string|max:7000000', 'filename' => 'nullable|string|max:255']);
        $user = $request->user();
        abort_unless($user, 401);
        $bytes = base64_decode($request->image, true);
        $mime = $bytes === false ? false : (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
        if ($bytes === false || strlen($bytes) > 5 * 1024 * 1024 || !isset($extensions[$mime]) || @getimagesizefromstring($bytes) === false) {
            throw \Illuminate\Validation\ValidationException::withMessages(['image' => 'Upload a valid JPG, PNG, WebP or GIF image up to 5 MB.']);
        }
        $extension = $extensions[$mime];
        $path = 'uploads/all/'.\Illuminate\Support\Str::uuid().'.'.$extension;
        $disk = config('filesystems.default') === 's3' ? 's3' : 'local';
        if ($disk === 's3') Storage::disk('s3')->put($path, $bytes, ['visibility' => 'public']);
        else {
            File::ensureDirectoryExists(public_path('uploads/all'));
            abort_if(file_put_contents(public_path($path), $bytes) === false, 500, 'Image could not be stored.');
        }
        $upload = new Upload;
        $upload->file_original_name = pathinfo(basename($request->filename ?? 'image'), PATHINFO_FILENAME);
        $upload->extension = $extension; $upload->file_name = $path; $upload->user_id = $user->id;
        $upload->type = 'image'; $upload->file_size = strlen($bytes); $upload->save();
        if ($avatar) { $user->avatar_original = $upload->id; $user->save(); }
        return response()->json(['result' => true, 'message' => 'Image updated', 'path' => uploaded_asset($upload->id), 'upload_id' => $upload->id]);
    }

    public function checkIfPhoneAndEmailAvailable()
    {
        $phone_available = false;
        $email_available = false;
        $phone_available_message = translate("User phone number not found");
        $email_available_message = translate("User email  not found");

        $user = User::find(auth()->user()->id);

        if ($user->phone != null || $user->phone != "") {
            $phone_available = true;
            $phone_available_message = translate("User phone number found");
        }

        if ($user->email != null || $user->email != "") {
            $email_available = true;
            $email_available_message = translate("User email found");
        }
        return response()->json(
            [
                'phone_available' => $phone_available,
                'email_available' => $email_available,
                'phone_available_message' => $phone_available_message,
                'email_available_message' => $email_available_message,
            ]
        );
    }
}
