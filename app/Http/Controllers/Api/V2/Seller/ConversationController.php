<?php

namespace App\Http\Controllers\Api\V2\Seller;

use App\Http\Resources\V2\MessageCollection;
use App\Http\Resources\V2\Seller\ConversationCollection;
use App\Http\Resources\V2\Seller\ConversationResource;
use Illuminate\Http\Request;
use App\Models\Conversation;
use App\Models\BusinessSetting;
use App\Models\Message;

class ConversationController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        if (BusinessSetting::where('type', 'conversation_system')->value('value') == 1) {
            $conversations = Conversation::where('receiver_id', auth()->user()->id)
                ->with(['sender', 'receiver'])->withMax('messages', 'created_at')->orderBy('updated_at', 'desc')
                ->paginate(min(50, max(1, (int) $request->input('per_page', 10))));
            return  ConversationResource::collection($conversations);
        } else {
            return $this->failed(translate('Conversation is disabled at this moment'));
        }
    }


    public function send_message_to_customer(Request $requrest)
    {
        $requrest->validate(['conversation_id' => 'required|integer', 'message' => 'required|string|max:5000']);
        $conversation = Conversation::whereKey($requrest->conversation_id)->where('receiver_id', auth()->id())->firstOrFail();
        $message = new Message;
        $message->conversation_id = $conversation->id;
        $message->user_id = auth()->id();
        $message->message = $requrest->message;
        $message->save();
        $conversation->sender_viewed = 0;
        $conversation->receiver_viewed = 1;
        $conversation->touch();
        return $this->success(translate('Message send successfully'));
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        $conversation = Conversation::findOrFail(decrypt($id));
        if ($conversation->sender_id == auth()->user()->id) {
            $conversation->sender_viewed = 1;
        } elseif ($conversation->receiver_id == auth()->user()->id) {
            $conversation->receiver_viewed = 1;
        }
        $conversation->save();

        return new ConversationCollection($conversation);
    }

    public function showMessages($id)
    {
        $conversation = Conversation::where('receiver_id', auth()->id())->findOrFail($id);
        $conversation->receiver_viewed = 1; $conversation->save();
        if ($conversation->receiver_id == auth()->user()->id) {
            $messages = Message::where("conversation_id",$id)->orderBy('created_at', 'DESC')->get();
            return new MessageCollection($messages);
        } else {
            return $this->failed(translate('You cannot see this message.'));
        }
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $conversation = Conversation::findOrFail(decrypt($id));
        foreach ($conversation->messages as $key => $message) {
            $message->delete();
        }
        if (Conversation::destroy(decrypt($id))) {
            flash(translate('Conversation has been deleted successfully'))->success();
            return back();
        }
    }
}
