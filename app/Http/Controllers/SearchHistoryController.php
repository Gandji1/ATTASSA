<?php
namespace App\Http\Controllers;

use App\Models\SearchHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SearchHistoryController extends Controller
{
    public function index()
    {
        return response()->json(
            SearchHistory::where('user_id', Auth::id())->latest()->limit(10)->get()
        );
    }

    public function clear()
    {
        SearchHistory::where('user_id', Auth::id())->delete();
        return response()->json(['cleared' => true]);
    }

    public function remove(SearchHistory $entry)
    {
        abort_unless($entry->user_id === Auth::id(), 403);
        $entry->delete();
        return response()->json(['deleted' => true]);
    }
}
