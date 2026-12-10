<?php

namespace App\Http\Resources\V2;

use Illuminate\Http\Resources\Json\ResourceCollection;

class NotificationCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'data' => $this->collection->map(function($data) {
                $notificationType = get_notification_type($data->notification_type_id, 'id');
                $notifyContent = $notificationType?->id ? $notificationType->getTranslation('default_text') : ($data->data['message'] ?? $data->data['title'] ?? 'Account update');
                if ($data->type == 'App\Notifications\OrderNotification'){
                    $notifyContent = str_replace('[[order_code]]', ($data->data['order_code'] ?? ''), $notifyContent);
                }
                return [
                    'id' => $data->id,
                    "isChecked" => false,
                    'type' => $data->type,
                    'read_at' => $data->read_at?->toISOString(),
                    'data' => $data->data,
                    'notification_text' => $notifyContent,
                    'image' => $notificationType ? uploaded_asset($notificationType->image) : null,
                    'date' => date("F j Y, g:i a", strtotime($data->created_at))
                ];
            })
        ];
    }

    public function with($request)
    {
        return [
            'success' => true,
            'status' => 200
        ];
    }
}
