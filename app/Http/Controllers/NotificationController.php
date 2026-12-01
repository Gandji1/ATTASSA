<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotificationController extends Controller
{
    public function index() {
        $notifications = Auth::user()->notifications()->latest()->paginate(30);
        return view('notifications.index', compact('notifications'));
    }

    public function markRead(string $id) {
        Auth::user()->notifications()->where('id',$id)->first()?->markAsRead();
        return response()->json(['read'=>true]);
    }

    public function markAllRead() {
        Auth::user()->unreadNotifications->markAsRead();
        return response()->json(['read'=>true]);
    }

    public function destroy(string $id) {
        Auth::user()->notifications()->where('id',$id)->delete();
        return response()->json(['deleted'=>true]);
    }

    public function count() {
        return response()->json(['count'=>Auth::user()->unreadNotifications()->count()]);
    }
}
