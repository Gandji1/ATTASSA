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
        if ($request->filled('q')) $query->whereLike('name', "%{$request->q}%");
        if ($request->filled('category')) $query->where('category',$request->category);
        $pages = $query->latest()->paginate(30);
        return view('admin.pages.index', compact('pages'));
    }

    public function verify(Page $page)
    {
        $page->update(['is_verified' => true]);
        \App\Support\Audit::log('verify_page', $page);
        return response()->json(['verified' => true]);
    }

    public function suspend(Page $page)
    {
        $page->update(['is_published' => false, 'is_banned' => true]);
        \App\Support\Audit::log('suspend_page', $page);
        return response()->json(['suspended' => true]);
    }

    public function restore(Page $page)
    {
        $page->update(['is_published' => true, 'is_banned' => false]);
        \App\Support\Audit::log('restore_page', $page);
        return response()->json(['restored' => true]);
    }

    public function destroy(Page $page)
    {
        \App\Support\Audit::log('delete_page', $page, ['name' => $page->name]);
        $page->delete();
        return response()->json(['deleted' => true]);
    }
}
