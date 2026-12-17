<?php
namespace App\Http\Controllers;
use App\Models\MarketplaceListing;
use App\Models\MarketplaceSave;
use App\Models\MarketplaceOffer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MarketplaceController extends Controller
{
    public function index(Request $request) {
        $query = MarketplaceListing::where('status','active')->with('images','seller');
        if ($request->filled('category')) $query->where('category',$request->category);
        if ($request->filled('q'))        $query->whereFullText(['title','description'],$request->q);
        if ($request->filled('price_min')) $query->where('price','>=',$request->price_min);
        if ($request->filled('price_max')) $query->where('price','<=',$request->price_max);
        if ($request->filled('condition')) $query->where('condition',$request->condition);
        $listings = $query->latest()->paginate(24);
        return view('marketplace.index', ['listings'=>$listings,'categories'=>self::CATEGORIES,'conditions'=>self::CONDITIONS]);
    }

    public const CATEGORIES = [
        'vehicles'=>'Véhicules','property'=>'Immobilier','electronics'=>'Électronique','fashion'=>'Mode',
        'home'=>'Maison & jardin','hobbies'=>'Loisirs','family'=>'Famille','services'=>'Services','other'=>'Autres',
    ];
    public const CONDITIONS = ['new'=>'Neuf','like_new'=>'Comme neuf','good'=>'Bon état','fair'=>'État correct','poor'=>'À rénover'];

    public function create() {
        return view('marketplace.create', ['categories'=>self::CATEGORIES,'conditions'=>self::CONDITIONS]);
    }

    public function seller() {
        $listings = MarketplaceListing::where('user_id', Auth::id())->with('images')->withCount('offers')->latest()->paginate(24);
        $offers   = MarketplaceOffer::whereIn('listing_id', MarketplaceListing::where('user_id', Auth::id())->select('id'))
            ->with('buyer','listing')->latest()->limit(20)->get();
        return view('marketplace.seller', compact('listings','offers'));
    }

    public function show(MarketplaceListing $listing) {
        $listing->increment('views_count');
        return view('marketplace.show', [
            'listing' => $listing->load('images','seller','offers'),
            'saved'   => MarketplaceSave::where(['user_id'=>Auth::id(),'listing_id'=>$listing->id])->exists(),
            'conditions' => self::CONDITIONS,
            'similar' => MarketplaceListing::where('category',$listing->category)->where('id','!=',$listing->id)->where('status','active')->with('images')->limit(8)->get(),
        ]);
    }

    public function store(Request $request) {
        $validated = $request->validate([
            'title'           =>'required|string|max:100',
            'description'     =>'nullable|string|max:3000',
            'category'        =>'required|string|max:80',
            'price'           =>'required|numeric|min:0',
            'price_negotiable'=>'boolean',
            'condition'       =>'nullable|in:new,like_new,good,fair,poor',
            'location_name'   =>'nullable|string|max:100',
            'images'          =>'required|array|min:1|max:10',
            'images.*'        =>'image|max:10240',
        ]);
        $listing = Auth::user()->marketplaceListings()->create($validated);
        foreach ($request->file('images', []) as $i => $img) {
            $listing->images()->create(['path'=>$img->store('marketplace/'.date('Y/m'), media_disk()),'sort_order'=>$i]);
        }
        return response()->json(['listing_id'=>$listing->id], 201);
    }

    public function update(Request $request, MarketplaceListing $listing) {
        abort_unless($listing->user_id === Auth::id(), 403);
        $listing->update($request->only(['title','description','price','price_negotiable','condition','status']));
        return response()->json(['success'=>true]);
    }

    public function destroy(MarketplaceListing $listing) {
        abort_unless($listing->user_id === Auth::id(), 403);
        $listing->delete();
        return response()->json(['deleted'=>true]);
    }

    public function save(MarketplaceListing $listing) {
        $saved = MarketplaceSave::firstOrCreate(['user_id'=>Auth::id(),'listing_id'=>$listing->id]);
        if ($saved->wasRecentlyCreated) $listing->increment('saves_count');
        return response()->json(['saved'=>true]);
    }

    public function unsave(MarketplaceListing $listing) {
        MarketplaceSave::where(['user_id'=>Auth::id(),'listing_id'=>$listing->id])->delete();
        $listing->decrement('saves_count');
        return response()->json(['saved'=>false]);
    }

    public function makeOffer(Request $request, MarketplaceListing $listing) {
        $request->validate(['amount'=>'required|numeric|min:1','message'=>'nullable|string|max:500']);
        abort_if($listing->user_id === Auth::id(), 400);
        $offer = MarketplaceOffer::create(['listing_id'=>$listing->id,'buyer_id'=>Auth::id(),'amount'=>$request->amount,'message'=>$request->message]);
        $listing->seller->notify(new \App\Notifications\MarketplaceOffer($listing, Auth::user(), $request->amount));
        return response()->json($offer, 201);
    }

    public function filter(Request $request) {
        $query = MarketplaceListing::where('status','active')->with('images');
        if ($request->category) $query->where('category',$request->category);
        if ($request->price_min) $query->where('price','>=',$request->price_min);
        if ($request->price_max) $query->where('price','<=',$request->price_max);
        if ($request->condition) $query->where('condition',$request->condition);
        return response()->json($query->latest()->limit(24)->get());
    }
}
