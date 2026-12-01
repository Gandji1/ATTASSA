<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\Page;
use Illuminate\Http\Request;

class PageManagerController extends Controller
{
    public function index(Request $request)
    {
        $query = Page::with('owner');
        if ($request->filled('q')) $query->where('name','like',"%{$request->q}%");
        if ($request->filled('category')) $query->where('category',$request->category);
        $pages = $query->latest()->paginate(30);
        return view('admin.pages.index', compact('pages'));
    }

    public function verify(Page $page)
    {
        $page->update(['is_verified' => true]);
        return response()->json(['verified' => true]);
    }

    public function suspend(Page $page)
    {
        $page->update(['is_published' => false, 'is_banned' => true]);
        return response()->json(['suspended' => true]);
    }

    public function restore(Page $page)
    {
        $page->update(['is_published' => true, 'is_banned' => false]);
        return response()->json(['restored' => true]);
    }

    public function destroy(Page $page)
    {
        $page->delete();
        return response()->json(['deleted' => true]);
    }
}
