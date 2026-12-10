<?php

namespace App\Http\Controllers\Api\V2\Seller;

use App\Models\Ticket;
use App\Models\TicketReply;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SupportTicketController extends Controller
{
    private function seller(Request $request)
    {
        abort_unless($request->user()?->user_type === 'seller' && !$request->user()->banned, 403, 'An active seller account is required.');
        return $request->user();
    }

    private function row(Ticket $ticket): array
    {
        return ['id' => (string) $ticket->id, 'subject' => $ticket->subject, 'date' => $ticket->created_at->format('d-m-Y'),
            'status' => match ($ticket->status) { 'solved', 'closed' => 'Solved', 'open' => 'Open', default => 'Pending' }];
    }

    public function index(Request $request)
    {
        $user = $this->seller($request);
        return response()->json(['data' => Ticket::where('user_id', $user->id)->latest('id')->get()->map(fn ($ticket) => $this->row($ticket))]);
    }

    public function store(Request $request)
    {
        $user = $this->seller($request);
        $input = $request->validate(['subject' => 'required|string|min:3|max:120', 'details' => 'required|string|min:10|max:2000']);
        $ticket = new Ticket;
        $ticket->user_id = $user->id;
        $ticket->code = now()->format('ymdHis').random_int(1000, 9999);
        $ticket->subject = strip_tags($input['subject']);
        $ticket->details = strip_tags($input['details']);
        $ticket->status = 'pending'; $ticket->viewed = 0; $ticket->client_viewed = 1;
        $ticket->save();
        return response()->json(['result' => true, 'data' => $this->row($ticket)], 201);
    }

    public function show(Request $request, $id)
    {
        $user = $this->seller($request);
        $ticket = Ticket::where('user_id', $user->id)->findOrFail($id);
        $replies = [['id' => 0, 'author' => $user->name, 'mine' => true, 'when' => $ticket->created_at->format('d-m-Y H:i'), 'text' => strip_tags($ticket->details ?? '')]];
        foreach ($ticket->ticketreplies()->with('user')->reorder()->orderBy('created_at')->orderBy('id')->get() as $reply) {
            $replies[] = ['id' => $reply->id, 'author' => $reply->user?->name ?? 'Support', 'mine' => (int) $reply->user_id === (int) $user->id, 'when' => $reply->created_at->format('d-m-Y H:i'), 'text' => strip_tags($reply->reply)];
        }
        return response()->json($this->row($ticket) + ['replies' => $replies]);
    }

    public function reply(Request $request, $id)
    {
        $user = $this->seller($request);
        $input = $request->validate(['reply' => 'required|string|min:2|max:2000']);
        DB::transaction(function () use ($user, $id, $input) {
            $ticket = Ticket::where('user_id', $user->id)->lockForUpdate()->findOrFail($id);
            $reply = new TicketReply;
            $reply->ticket_id = $ticket->id; $reply->user_id = $user->id; $reply->reply = strip_tags($input['reply']); $reply->save();
            $ticket->status = 'pending'; $ticket->viewed = 0; $ticket->save();
        });
        return response()->json(['result' => true, 'message' => 'Reply saved']);
    }
}
