<?php

namespace App\Http\Controllers\Api\V2;
use App\Http\Resources\V2\NotificationCollection;
use DB;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function allNotification()
    {
        $notifications = auth()->user()->notifications()->get();
        return new NotificationCollection($notifications);
    }

    public function unreadNotifications(){
        $notifications = auth()->user()->unreadNotifications()->get();
        return response()->json([
            'count' => $notifications->count(),
            'data' => new NotificationCollection($notifications),
        ]);
    }

    public function bulkDelete(Request $request){
        $ids = $request->notification_ids;
        if (is_string($ids)) {
            $ids = json_decode($ids, true) ?? array_map(fn ($id) => trim(trim($id), "\"'"), explode(',', trim($ids, '[]')));
        }
        $request->merge(['notification_ids' => $ids]);
        $input = $request->validate(['notification_ids' => 'required|array|min:1|max:100', 'notification_ids.*' => 'required|string']);
        auth()->user()->notifications()->whereIn('id', $input['notification_ids'])->delete();
        return $this->success('Notifications deleted successfully');
    }

    public function notificationMarkAsRead() {
        auth()->user()->unreadNotifications()->update(['read_at' => now()]);
        return $this->success('Notifications marked as read');
    }
}
