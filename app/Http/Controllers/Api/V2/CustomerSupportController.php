<?php

namespace App\Http\Controllers\Api\V2;

use App\Models\Ticket;
use App\Models\TicketReply;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomerSupportController extends Controller
{
    private function row(Ticket $ticket): array
    {
        // Category is stored in the existing subject field; no duplicate ticket table.
        $category = 'other';
        $subject = $ticket->subject;
        if (preg_match('/^\[(orders|payments|account|other)\] (.*)$/s', $subject, $match)) {
            $category = $match[1]; $subject = $match[2];
        }
        return ['id' => (string) $ticket->id, 'code' => (string) $ticket->code, 'subject' => $subject,
            'category' => $category, 'status' => match ($ticket->status) { 'solved', 'closed' => 'solved', 'open' => 'open', default => 'pending' },
            'updatedAt' => $ticket->updated_at->toISOString()];
    }

    public function index()
    {
        return response()->json(['data' => Ticket::where('user_id', auth()->id())->latest('updated_at')->get()->map(fn ($ticket) => $this->row($ticket))]);
    }

    public function store(Request $request)
    {
        $input = $request->validate(['category' => 'required|in:orders,payments,account,other', 'subject' => 'required|string|min:3|max:120', 'message' => 'required|string|min:10|max:5000']);
        $ticket = new Ticket;
        $ticket->user_id = auth()->id(); $ticket->code = now()->format('ymdHis').random_int(1000, 9999);
        $ticket->subject = '['.$input['category'].'] '.strip_tags($input['subject']);
        $ticket->details = strip_tags($input['message']); $ticket->status = 'pending'; $ticket->viewed = 0; $ticket->client_viewed = 1;
        $ticket->save();
        return response()->json(['result' => true, 'id' => (string) $ticket->id], 201);
    }

    public function show($id)
    {
        $ticket = Ticket::where('user_id', auth()->id())->findOrFail($id);
        $messages = [['id' => 'initial', 'from' => 'customer', 'author' => auth()->user()->name, 'body' => strip_tags($ticket->details ?? ''), 'at' => $ticket->created_at->toISOString()]];
        foreach ($ticket->ticketreplies()->with('user')->reorder()->orderBy('created_at')->orderBy('id')->get() as $reply) {
            $messages[] = ['id' => (string) $reply->id, 'from' => (int) $reply->user_id === (int) auth()->id() ? 'customer' : 'support',
                'author' => $reply->user?->name ?? 'Support', 'body' => strip_tags($reply->reply), 'at' => $reply->created_at->toISOString()];
        }
        return response()->json(['data' => $this->row($ticket) + ['messages' => $messages]]);
    }

    public function reply(Request $request, $id)
    {
        $input = $request->validate(['message' => 'required|string|min:2|max:5000']);
        DB::transaction(function () use ($id, $input) {
            $ticket = Ticket::where('user_id', auth()->id())->lockForUpdate()->findOrFail($id);
            $reply = new TicketReply;
            $reply->ticket_id = $ticket->id; $reply->user_id = auth()->id(); $reply->reply = strip_tags($input['message']); $reply->save();
            $ticket->status = 'pending'; $ticket->viewed = 0; $ticket->save();
        });
        return $this->success('Reply saved');
    }
}
