<?php

namespace App\Http\Controllers;

use App\Models\InternalMessage;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InternalMessageController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'folder' => ['sometimes', 'in:inbox,sent'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $user = $request->user();
        $folder = $filters['folder'] ?? 'inbox';

        $messages = InternalMessage::query()
            ->with('sender:id,name')
            ->when($folder === 'inbox', function ($query) use ($user) {
                $query->whereHas('recipients', fn ($recipients) => $recipients->whereKey($user->id))
                    ->with(['recipients' => fn ($recipients) => $recipients->whereKey($user->id)]);
            })
            ->when($folder === 'sent', function ($query) use ($user) {
                $query->where('sender_id', $user->id)
                    ->with('recipients:id,name');
            })
            ->latest()
            ->paginate(20);

        $messages->getCollection()->transform(function (InternalMessage $message) use ($folder) {
            if ($folder === 'inbox') {
                $message->setAttribute('read_at', $message->recipients->first()?->pivot?->read_at);
            } else {
                $message->setAttribute('recipient_count', $message->recipients->count());
                $message->setAttribute('recipient_names', $message->recipients->pluck('name')->values());
            }

            $message->unsetRelation('recipients');

            return $message;
        });

        return response()->json([
            'data' => $messages,
            'unread_count' => DB::table('internal_message_recipients')
                ->where('user_id', $user->id)
                ->whereNull('read_at')
                ->count(),
        ]);
    }

    public function recipients(Request $request): JsonResponse
    {
        $users = User::query()
            ->where('status', 'active')
            ->where('id', '!=', $request->user()->id)
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return response()->json(['data' => $users]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'recipient_id' => ['nullable', 'integer', 'exists:users,id'],
            'subject' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
        ]);
        $sender = $request->user();

        if (!empty($data['recipient_id'])) {
            $recipient = User::query()->findOrFail($data['recipient_id']);
            if ((int) $recipient->id === (int) $sender->id || $recipient->status !== 'active') {
                throw ValidationException::withMessages([
                    'recipient_id' => 'Choose an active user other than yourself.',
                ]);
            }
            $recipientIds = [$recipient->id];
            $isBroadcast = false;
        } else {
            $recipientIds = User::query()
                ->where('status', 'active')
                ->where('id', '!=', $sender->id)
                ->pluck('id')
                ->all();
            $isBroadcast = true;
        }

        if ($recipientIds === []) {
            throw ValidationException::withMessages([
                'recipient_id' => 'There are no active recipients for this message.',
            ]);
        }

        $message = DB::transaction(function () use ($sender, $data, $recipientIds, $isBroadcast) {
            $message = InternalMessage::query()->create([
                'sender_id' => $sender->id,
                'subject' => $data['subject'],
                'body' => $data['body'],
                'is_broadcast' => $isBroadcast,
            ]);
            $message->recipients()->attach($recipientIds);

            return $message;
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Message sent successfully.',
            'data' => $message->load('sender:id,name')->loadCount('recipients'),
        ], 201);
    }

    public function markRead(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $message = InternalMessage::query()
            ->whereHas('recipients', fn ($query) => $query->whereKey($user->id))
            ->findOrFail($id);

        $message->recipients()->updateExistingPivot($user->id, ['read_at' => now()]);

        return response()->json([
            'status' => 'success',
            'unread_count' => DB::table('internal_message_recipients')
                ->where('user_id', $user->id)
                ->whereNull('read_at')
                ->count(),
        ]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json([
            'unread_count' => DB::table('internal_message_recipients')
                ->where('user_id', $request->user()->id)
                ->whereNull('read_at')
                ->count(),
        ]);
    }
}
