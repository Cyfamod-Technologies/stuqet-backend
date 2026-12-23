<?php

namespace App\Http\Resources\V2\Seller;

use Illuminate\Http\Resources\Json\JsonResource;

class ConversationResource extends JsonResource
{

    public function toArray($request)
    {
        //dd(uploaded_asset($this->sender->avatar_original));
        $image="";
        $name="";
        if (auth()->user()->id == $this->sender_id) {
            $image = uploaded_asset($this->receiver->avatar_original);
            $name = $this->receiver->name;
        } else {
            $image = $this->sender ? uploaded_asset($this->sender->avatar_original) : '';
            $name =  $this->sender ? $this->sender->name : '';
        }
        return [
            'id'    => $this->id,
            'image' => $image,
            'name'  => $name,
            'title' => $this->title,
            'is_seen' => (bool) $this->receiver_viewed,
            // withMax returns the raw database value (app timezone, no offset); send ISO 8601 with Z so
            // apps don't read it as local time (bug sheet TSK 00287).
            'last_message_at' => $this->messages_max_created_at
                ? \Carbon\Carbon::parse($this->messages_max_created_at, config('app.timezone'))->toISOString()
                : $this->updated_at?->toISOString(),
        ];
    }
}
