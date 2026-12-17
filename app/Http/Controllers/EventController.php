<?php
namespace App\Http\Controllers;
use App\Models\Event;
use App\Models\EventGuest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class EventController extends Controller
{
    public function index() {
        $user = Auth::user();
        return view('events.index', [
            'going'     => EventGuest::where('user_id',$user->id)->where('status','going')->with('event')->get()->pluck('event'),
            'interested'=> EventGuest::where('user_id',$user->id)->where('status','interested')->with('event')->get()->pluck('event'),
            'upcoming'  => Event::public()->where('starts_at','>',now())->orderBy('starts_at')->limit(20)->get(),
        ]);
    }

    public function show(Event $event) {
        return view('events.show', [
            'event'      => $event->load('organizer','coOrganizers.user'),
            'userStatus' => $event->userStatus(Auth::id()),
            'going'      => $event->guests()->where('status','going')->with('user')->limit(6)->get(),
            'interested' => $event->guests()->where('status','interested')->count(),
        ]);
    }

    public function store(Request $request) {
        $validated = $request->validate([
            'title'       =>'required|string|max:100',
            'description' =>'nullable|string|max:10000',
            'type'        =>'required|in:in_person,online',
            'privacy'     =>'required|in:public,friends,private',
            'location_name'=>'nullable|string|max:200',
            'online_link' =>'nullable|url',
            'starts_at'   =>'required|date|after:now',
            'ends_at'     =>'nullable|date|after:starts_at',
            'is_paid'     =>'boolean',
            'ticket_price'=>'nullable|numeric|min:0',
        ]);
        $event = Auth::user()->events()->create([...$validated,'slug'=>$this->uniqueSlug($request->title),'eventable_type'=>'App\\Models\\User','eventable_id'=>Auth::id()]);
        if ($request->hasFile('cover')) {
            $event->update(['cover_photo' => $request->file('cover')->store('events', media_disk())]);
        }
        EventGuest::create(['event_id'=>$event->id,'user_id'=>Auth::id(),'status'=>'going']);
        return response()->json(['event_id'=>$event->id,'slug'=>$event->slug], 201);
    }

    public function rsvp(Request $request, Event $event) {
        $request->validate(['status'=>'required|in:going,interested,not_going']);
        $guest = EventGuest::updateOrCreate(
            ['event_id'=>$event->id,'user_id'=>Auth::id()],
            ['status'=>$request->status]
        );
        $counts = ['going'=>$event->guests()->where('status','going')->count(),'interested'=>$event->guests()->where('status','interested')->count()];
        $event->update(['going_count'=>$counts['going'],'interested_count'=>$counts['interested']]);
        return response()->json(['status'=>$request->status,'counts'=>$counts]);
    }

    public function invite(Request $request, Event $event) {
        $this->authorize('update',$event);
        $request->validate(['user_ids'=>'required|array','user_ids.*'=>'exists:users,id']);
        foreach ($request->user_ids as $uid) {
            EventGuest::firstOrCreate(['event_id'=>$event->id,'user_id'=>$uid],['status'=>'invited','invited_by'=>Auth::id()]);
            \App\Models\User::find($uid)?->notify(new \App\Notifications\EventInvited($event, Auth::user()));
        }
        $event->increment('invited_count', count($request->user_ids));
        return response()->json(['invited'=>count($request->user_ids)]);
    }

    public function destroy(Event $event) {
        $this->authorize('delete',$event);
        $event->delete();
        return response()->json(['deleted'=>true]);
    }

    private function uniqueSlug(string $title): string {
        $slug = Str::slug($title);
        $i=1;
        while (Event::where('slug',$slug)->exists()) $slug=Str::slug($title).'-'.$i++;
        return $slug;
    }
}
