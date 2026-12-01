<?php
namespace App\Http\Controllers;
use App\Models\Call;
use App\Models\Conversation;
use App\Events\CallSignal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class CallController extends Controller
{
    public function initiate(Request $request)
    {
        $request->validate(['conversation_id'=>'required|exists:conversations,id','type'=>'required|in:audio,video']);
        $conv = Conversation::findOrFail($request->conversation_id);
        abort_unless($conv->participants()->where('user_id', Auth::id())->exists(), 403);
        $call = Call::create(['conversation_id'=>$conv->id,'initiator_id'=>Auth::id(),'type'=>$request->type,'status'=>'ringing']);
        $call->participants()->create(['user_id'=>Auth::id(),'status'=>'joined','joined_at'=>now()]);
        broadcast(new \App\Events\CallStarted($call))->toOthers();
        return response()->json($call->load('initiator'));
    }

    public function signal(Request $request, Call $call)
    {
        $request->validate(['signal' => 'required|array']);
        abort_unless($call->participants()->where('user_id', Auth::id())->exists() || $call->initiator_id === Auth::id(), 403);
        broadcast(new CallSignal($call, Auth::user(), $request->signal))->toOthers();
        return response()->json(['ok' => true]);
    }

    public function join(Call $call)
    {
        abort_if($call->status === 'ended', 400);
        $call->participants()->updateOrCreate(['user_id'=>Auth::id()],['status'=>'joined','joined_at'=>now()]);
        if ($call->status === 'ringing') $call->update(['status'=>'active','started_at'=>now()]);
        return response()->json(['joined' => true]);
    }

    public function end(Call $call)
    {
        abort_unless($call->initiator_id === Auth::id() || $call->participants()->where('user_id',Auth::id())->exists(), 403);
        $call->participants()->where('user_id',Auth::id())->update(['status'=>'left','left_at'=>now()]);
        $remaining = $call->participants()->where('status','joined')->count();
        if ($remaining === 0) {
            $duration = $call->started_at ? now()->diffInSeconds($call->started_at) : 0;
            $call->update(['status'=>'ended','ended_at'=>now(),'duration'=>$duration]);
        }
        broadcast(new CallSignal($call, Auth::user(), ['type'=>'end']))->toOthers();
        return response()->json(['ended' => true]);
    }

    public function createRoom(Request $request)
    {
        $request->validate(['type'=>'in:audio,video']);
        $call = Call::create(['initiator_id'=>Auth::id(),'type'=>$request->type ?? 'video','status'=>'active','is_room'=>true,'room_link_token'=>Str::random(12),'started_at'=>now()]);
        $call->participants()->create(['user_id'=>Auth::id(),'status'=>'joined','joined_at'=>now()]);
        return response()->json(['room_url'=>url('/rooms/'.$call->room_link_token),'call'=>$call]);
    }

    public function joinRoom(string $token)
    {
        $call = Call::where('room_link_token',$token)->where('is_room',true)->where('status','active')->firstOrFail();
        return view('calls.room', compact('call'));
    }
}
