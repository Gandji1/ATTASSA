<?php
namespace App\Http\Controllers;

use App\Models\UserWorkEducation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class WorkEducationController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'type'              => 'required|in:work,education',
            'organization'      => 'required|string|max:200',
            'position_or_degree'=> 'nullable|string|max:200',
            'location'          => 'nullable|string|max:200',
            'start_date'        => 'nullable|date',
            'end_date'          => 'nullable|date|after_or_equal:start_date',
            'is_current'        => 'boolean',
            'description'       => 'nullable|string|max:500',
            'privacy'           => 'in:public,friends,only_me',
        ]);
        $entry = UserWorkEducation::create([...$validated, 'user_id' => Auth::id()]);
        return response()->json($entry, 201);
    }

    public function update(Request $request, UserWorkEducation $entry)
    {
        abort_unless($entry->user_id === Auth::id(), 403);
        $entry->update($request->validate([
            'organization'       => 'sometimes|string|max:200',
            'position_or_degree' => 'nullable|string|max:200',
            'location'           => 'nullable|string|max:200',
            'start_date'         => 'nullable|date',
            'end_date'           => 'nullable|date',
            'is_current'         => 'boolean',
            'description'        => 'nullable|string|max:500',
            'privacy'            => 'in:public,friends,only_me',
        ]));
        return response()->json($entry->fresh());
    }

    public function destroy(UserWorkEducation $entry)
    {
        abort_unless($entry->user_id === Auth::id(), 403);
        $entry->delete();
        return response()->json(['deleted' => true]);
    }
}
