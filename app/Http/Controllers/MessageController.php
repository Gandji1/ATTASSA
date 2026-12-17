<?php
namespace App\Http\Controllers;
use App\Models\Conversation;
use App\Models\Message;
use App\Events\MessageSent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class MessageController extends Controller
{
    public function index(Conversation $conversation, Request $request)
    {
        abort_unless($conversation->participants()->where('user_id', Auth::id())->exists(), 403);
        $messages = $conversation->messages()
            ->whereDoesntHave('deletions', fn($q) => $q->where('user_id', Auth::id()))
            ->where('is_deleted_for_all', false)
            ->with('sender','reactions','replyTo.sender')
            ->latest()
            ->paginate(30);
        return response()->json($messages);
    }

    public function store(Request $request)
    {
        $request->validate([
            'conversation_id' => 'required|exists:conversations,id',
            'content'         => 'nullable|string|max:20000',
            'reply_to_id'     => 'nullable|exists:messages,id',
            'attachments'     => 'nullable|array|max:10',
            'attachments.*'   => 'file|max:102400',
            'gif_url'         => 'nullable|url',
            'type'            => 'in:text,image,video,audio,file,gif',
        ]);

        $conv = Conversation::findOrFail($request->conversation_id);
        abort_unless($conv->participants()->where('user_id', Auth::id())->whereNull('left_at')->exists(), 403);

        $attachment = null;
        $attachmentName = null;
        $attachmentSize = null;
        if ($request->hasFile('attachments')) {
            $file = $request->file('attachments')[0];
            $attachment = $file->store('messages/'.date('Y/m'), media_disk());
            $attachmentName = $file->getClientOriginalName();
            $attachmentSize = $file->getSize();
        }

        $message = $conv->messages()->create([
            'sender_id'       => Auth::id(),
            'reply_to_id'     => $request->reply_to_id,
            'type'            => $attachment ? $this->detectType($attachmentName) : ($request->gif_url ? 'gif' : 'text'),
            'content'         => $request->content,
            'attachment'      => $attachment,
            'attachment_name' => $attachmentName,
            'attachment_size' => $attachmentSize,
            'gif_url'         => $request->gif_url,
            'sent_at'         => now(),
        ]);

        $message->load('sender','replyTo.sender');
        broadcast(new MessageSent($message))->toOthers();

        return response()->json($message, 201);
    }

    public function destroy(Message $message)
    {
        abort_unless($message->sender_id === Auth::id(), 403);
        $request = request();
        if ($request->boolean('for_all')) {
            $message->update(['is_deleted_for_all' => true, 'content' => null]);
        } else {
            $message->deletions()->firstOrCreate(['user_id' => Auth::id()]);
        }
        return response()->json(['deleted' => true]);
    }

    public function react(Request $request, Message $message)
    {
        $request->validate(['emoji' => 'required|string|max:10']);
        $existing = $message->reactions()->where('user_id', Auth::id())->first();
        if ($existing) {
            $existing->emoji === $request->emoji ? $existing->delete() : $existing->update(['emoji' => $request->emoji]);
        } else {
            $message->reactions()->create(['user_id' => Auth::id(), 'emoji' => $request->emoji]);
        }
        return response()->json($message->reactions()->get()->groupBy('emoji')->map->count());
    }

    public function pin(Message $message)
    {
        $conv = $message->conversation;
        abort_unless($conv->participants()->where('user_id', Auth::id())->where('role','admin')->exists(), 403);
        \App\Models\PinnedMessage::firstOrCreate(['conversation_id'=>$conv->id,'message_id'=>$message->id,'pinned_by'=>Auth::id()]);
        return response()->json(['pinned' => true]);
    }

    private function detectType(string $name): string
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        return match(true) {
            in_array($ext, ['jpg','jpeg','png','gif','webp']) => 'image',
            in_array($ext, ['mp4','mov','avi','webm'])        => 'video',
            in_array($ext, ['mp3','ogg','wav','m4a'])         => 'audio',
            default                                            => 'file',
        };
    }

    public function forward(Request $request, Message $message)
    {
        $request->validate(['conversation_ids' => 'required|array|max:5', 'conversation_ids.*' => 'exists:conversations,id']);
        $me = Auth::user();
        foreach ($request->conversation_ids as $convId) {
            $conv = \App\Models\Conversation::find($convId);
            if (!$conv || !$conv->participants()->where('user_id', $me->id)->exists()) continue;
            $fwd = $conv->messages()->create([
                'sender_id'           => $me->id,
                'type'                => $message->type,
                'content'             => $message->content,
                'attachment'          => $message->attachment,
                'attachment_name'     => $message->attachment_name,
                'attachment_size'     => $message->attachment_size,
                'gif_url'             => $message->gif_url,
                'forwarded_from_id'   => $message->id,
                'sent_at'             => now(),
            ]);
            broadcast(new \App\Events\MessageSent($fwd))->toOthers();
        }
        return response()->json(['forwarded' => true]);
    }
}
