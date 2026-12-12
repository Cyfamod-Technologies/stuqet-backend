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
        return ['code' => (string) $ticket->code, 'id' => (string) $ticket->id, 'subject' => $ticket->subject, 'date' => $ticket->created_at->format('d-m-Y'),
            'status' => match ($ticket->status) { 'solved', 'closed' => 'Solved', 'open' => 'Open', default => 'Pending' }];
    }

    public function index(Request $request)
    {
        $user = $this->seller($request);
        $request->validate(['per_page' => 'nullable|integer|between:1,50']);
        $query = Ticket::where('user_id', $user->id)->latest('id');
        if ($request->has('per_page')) { $page = $query->paginate($request->per_page); return response()->json(['data' => $page->getCollection()->map(fn ($ticket) => $this->row($ticket)), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]]); }
        return response()->json(['data' => $query->get()->map(fn ($ticket) => $this->row($ticket))]);
    }

    public function store(Request $request)
    {
        $user = $this->seller($request);
        $input = $request->validate(['subject' => 'required|string|min:3|max:120', 'details' => 'required|string|min:10|max:2000', 'attachments' => ['nullable', 'string', 'regex:/^\d+(,\d+)*$/']]);
        $this->ownedAttachments($input['attachments'] ?? '', $user->id);
        $ticket = new Ticket;
        $ticket->user_id = $user->id;
        $ticket->code = now()->format('ymdHis').random_int(1000, 9999);
        $ticket->files = $input['attachments'] ?? null;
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
        $replies = [['id' => 0, 'author' => $user->name, 'mine' => true, 'when' => $ticket->created_at->format('d-m-Y H:i'), 'attachments' => $this->attachmentUrls($ticket->files), 'text' => strip_tags($ticket->details ?? '')]];
        foreach ($ticket->ticketreplies()->with('user')->reorder()->orderBy('created_at')->orderBy('id')->get() as $reply) {
            $replies[] = ['id' => $reply->id, 'author' => $reply->user?->name ?? 'Support', 'mine' => (int) $reply->user_id === (int) $user->id, 'when' => $reply->created_at->format('d-m-Y H:i'), 'attachments' => $this->attachmentUrls($reply->files), 'text' => strip_tags($reply->reply)];
        }
        return response()->json($this->row($ticket) + ['replies' => $replies]);
    }

    public function reply(Request $request, $id)
    {
        $user = $this->seller($request);
        $input = $request->validate(['reply' => 'required_without:attachments|nullable|string|min:2|max:2000', 'attachments' => ['nullable', 'string', 'regex:/^\d+(,\d+)*$/']]);
        $this->ownedAttachments($input['attachments'] ?? '', $user->id);
        DB::transaction(function () use ($user, $id, $input) {
            $ticket = Ticket::where('user_id', $user->id)->lockForUpdate()->findOrFail($id);
            $reply = new TicketReply;
            $reply->ticket_id = $ticket->id; $reply->user_id = $user->id; $reply->files = $input['attachments'] ?? null; $reply->reply = strip_tags($input['reply'] ?? ''); $reply->save();
            $ticket->status = 'pending'; $ticket->viewed = 0; $ticket->save();
        });
        return response()->json(['result' => true, 'message' => 'Reply saved']);
    }
    private function ownedAttachments(string $files, int $userId): void
    {
        foreach (array_filter(explode(',', $files)) as $id) {
            if (!\App\Models\Upload::whereKey($id)->where('user_id', $userId)->where('type', 'image')->exists()) throw \Illuminate\Validation\ValidationException::withMessages(['attachments' => 'Choose images uploaded by your account.']);
        }
    }
    private function attachmentUrls(?string $files): array
    {
        return array_values(array_filter(array_map(fn ($id) => uploaded_asset($id), array_filter(explode(',', $files ?? '')))));
    }
}
