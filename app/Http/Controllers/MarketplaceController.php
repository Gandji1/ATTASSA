<?php
namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\MarketplaceListing;
use App\Models\MarketplaceOffer;
use App\Models\MarketplaceSave;
use App\Services\MarketplaceOfferService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class MarketplaceController extends Controller
{
    public const CATEGORIES = [
        'vehicles'=>'Véhicules','property'=>'Immobilier','electronics'=>'Électronique','fashion'=>'Mode',
        'home'=>'Maison & jardin','sports'=>'Sport et fitness','hobbies'=>'Loisirs','family'=>'Famille',
        'agriculture'=>'Agriculture et élevage','food'=>'Alimentation','beauty'=>'Beauté et santé','services'=>'Services','other'=>'Autres',
    ];
    public const CONDITIONS = ['new'=>'Neuf','like_new'=>'Comme neuf','good'=>'Bon état','fair'=>'État correct','poor'=>'À rénover'];
    public const SORTS = ['relevant' => 'Pour vous (populaires et récentes)', 'recent' => 'Plus récentes', 'price_asc' => 'Prix croissant', 'price_desc' => 'Prix décroissant'];

    public function __construct(private MarketplaceOfferService $offers) {}

    /** Requête commune au parcours HTML et à l'API JSON : filtres, visibilité, tri. */
    private function browseQuery(Request $request)
    {
        $request->validate([
            'category'  => ['nullable', Rule::in(array_keys(self::CATEGORIES))],
            'condition' => ['nullable', Rule::in(array_keys(self::CONDITIONS))],
            'sort'      => ['nullable', Rule::in(array_keys(self::SORTS))],
            'price_min' => 'nullable|numeric|min:0',
            'price_max' => 'nullable|numeric|min:0',
            'q'         => 'nullable|string|max:100',
            'location'  => 'nullable|string|max:100',
            'group'     => 'nullable|integer',
        ]);
        $me = Auth::user();
        $query = MarketplaceListing::visibleTo($me, browse: true)->with('images', 'seller')
            ->select('marketplace_listings.*')->selectRaw(MarketplaceListing::boostedSql().' as boosted');

        if ($request->input('tab') === 'saved') {
            $query->whereIn('marketplace_listings.id', MarketplaceSave::where('user_id', $me->id)->select('listing_id'));
        }
        return $query
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->category))
            ->when($request->filled('condition'), fn ($q) => $q->where('condition', $request->condition))
            ->when($request->filled('price_min'), fn ($q) => $q->where('price', '>=', $request->price_min))
            ->when($request->filled('price_max'), fn ($q) => $q->where('price', '<=', $request->price_max))
            ->when($request->filled('location'), fn ($q) => $q->whereLike('location_name', '%'.$request->location.'%'))
            ->when($request->filled('group'), fn ($q) => $q->where('group_id', $request->group))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($s) => $s
                ->whereLike('title', '%'.$request->q.'%')->orWhereLike('description', '%'.$request->q.'%')))
            ->when($request->input('sort') === 'price_asc', fn ($q) => $q->orderBy('price')->orderByDesc('id'),
                fn ($q) => match ($request->input('sort')) {
                    'price_desc' => $q->orderByDesc('price')->orderByDesc('id'),
                    'recent'     => $q->latest()->orderByDesc('id'),
                    // « Pour vous » (défaut) : les annonces regardées, enregistrées et sur lesquelles on fait des offres remontent ;
                    // le temps les fait redescendre ; une annonce toute neuve est d'abord montrée à tout le monde.
                    default      => $q->orderByRaw(MarketplaceListing::boostedSql().' DESC')->orderByRaw(self::relevanceSql().' DESC')->orderByDesc('marketplace_listings.id'),
                });
    }

    /** Rang d'une annonce : (vues×0,2 + enregistrements×3 + offres×4 + 1) / (âge en heures + 2)^1,2 ; ×3 pendant les 6 premières heures. */
    public static function relevanceSql(): string
    {
        $age = 'GREATEST('.\App\Support\Sql::ageHours('marketplace_listings.created_at').', 0)';
        return "((COALESCE(marketplace_listings.views_count,0) * 0.2 + COALESCE(marketplace_listings.saves_count,0) * 3"
            ." + (SELECT COUNT(*) FROM marketplace_offers mo WHERE mo.listing_id = marketplace_listings.id) * 4 + 1) / POWER($age + 2, 1.2))"
            ." * (CASE WHEN $age < 6 THEN 3 ELSE 1 END)";
    }

    /** Annonces parues depuis mon dernier contrôle (même visibilité et mêmes filtres que le parcours). GET /marketplace/fresh?after=ID */
    public function fresh(Request $request)
    {
        $after = (int) $request->input('after', 0);
        $q = $this->browseQuery($request)->reorder()->where('marketplace_listings.id', '>', $after)->where('marketplace_listings.user_id', '!=', Auth::id());
        return response()->json(['count' => (clone $q)->count(), 'latest_id' => (int) (clone $q)->max('marketplace_listings.id')])->header('Cache-Control', 'no-store');
    }

    public function index(Request $request)
    {
        if (! Auth::check()) return redirect()->route('visiteur.marketplace');
        $listings = $this->browseQuery($request)->paginate(24);
        return view('marketplace.index', [
            'listings' => $listings, 'categories' => self::CATEGORIES, 'conditions' => self::CONDITIONS,
            'sorts' => self::SORTS, 'tab' => $request->input('tab') === 'saved' ? 'saved' : 'all',
        ]);
    }

    /** Même requête que le parcours (filtres + visibilité), en JSON. */
    public function filter(Request $request)
    {
        return response()->json($this->browseQuery($request)->paginate(24)->through(fn ($l) => [
            'id' => $l->id, 'title' => $l->title, 'price' => $l->price, 'currency' => $l->currency, 'status' => $l->status,
            'category' => $l->category, 'condition' => $l->condition, 'location_name' => $l->location_name,
            'image' => $l->first_image_url, 'url' => route('marketplace.show', $l), 'boosted' => (bool) $l->boosted,
        ]));
    }

    /** Groupes dans lesquels l'utilisateur peut publier une annonce. */
    private function myGroups()
    {
        return Group::where('is_banned', false)
            ->whereIn('id', \App\Models\GroupMember::where('user_id', Auth::id())->where('status', 'approved')->select('group_id'))
            ->orderBy('name')->get(['id', 'name']);
    }

    public function create()
    {
        return view('marketplace.form', ['listing' => null, 'categories' => self::CATEGORIES, 'conditions' => self::CONDITIONS, 'groups' => $this->myGroups()]);
    }

    public function edit(MarketplaceListing $listing)
    {
        abort_unless($listing->user_id === Auth::id(), 403);
        return view('marketplace.form', ['listing' => $listing->load('images'), 'categories' => self::CATEGORIES, 'conditions' => self::CONDITIONS, 'groups' => $this->myGroups()]);
    }

    /** Espace vendeur : mes annonces, offres reçues, offres envoyées. */
    public function seller()
    {
        $me = Auth::id();
        $mine = MarketplaceListing::where('user_id', $me);
        $listings = (clone $mine)->with('images')->withCount(['offers', 'offers as open_offers_count' => fn ($q) => $q->whereIn('status', MarketplaceOffer::OPEN)])->latest()->paginate(24);
        $received = MarketplaceOffer::whereIn('listing_id', (clone $mine)->withTrashed()->select('id'))
            ->with('buyer', 'listing')->orderByRaw("case status when 'pending' then 0 when 'countered' then 1 else 2 end")->latest()->limit(50)->get();
        $sent = MarketplaceOffer::where('buyer_id', $me)->with('listing.seller', 'listing.images')->latest()->limit(50)->get();
        return view('marketplace.seller', compact('listings', 'received', 'sent'));
    }

    public function show(Request $request, MarketplaceListing $listing)
    {
        if (! Auth::check()) return app(\App\Http\Controllers\VisiteurController::class)->listing($listing);
        $me = Auth::user();
        abort_unless(MarketplaceListing::visibleTo($me)->whereKey($listing->id)->exists(), 404);
        $mine = $listing->user_id === $me->id;

        // Une vue par visiteur et par session (le vendeur ne gonfle pas ses propres chiffres)
        $seen = $request->session()->get('mk_seen', []);
        if (!$mine && !in_array($listing->id, $seen, true)) {
            $listing->increment('views_count');
            $request->session()->put('mk_seen', array_slice([...$seen, $listing->id], -200));
        }

        $listing->load('images', 'seller', 'group', 'buyer');
        $orders = app(\App\Services\MarketplaceOrderService::class);
        $secure = null;
        if (! $mine) {
            $myOrder = \App\Models\MarketplaceOrder::where('listing_id', $listing->id)->where('buyer_id', $me->id)->whereIn('status', \App\Models\MarketplaceOrder::HELD)->latest('id')->first();
            $amount = $orders->priceFor($listing, $me);
            $secure = ['order' => $myOrder, 'blocked' => $myOrder ? null : $orders->cannotPay($listing, $me), 'amount' => $amount,
                       'balance' => (float) \App\Models\Wallet::forUser($me)->balance - app(\App\Services\Dotation::class)->bloquee($me)];
        }
        return view('marketplace.show', [
            'secure'     => $secure,
            'openOrder'  => $mine ? $listing->openOrder() : null,
            'listing'    => $listing,
            'mine'       => $mine,
            'saved'      => MarketplaceSave::where(['user_id' => $me->id, 'listing_id' => $listing->id])->exists(),
            'conditions' => self::CONDITIONS,
            'myOffer'    => $mine ? null : MarketplaceOffer::where('listing_id', $listing->id)->where('buyer_id', $me->id)->latest()->first(),
            'offers'     => $mine ? $listing->offers()->with('buyer')->latest()->get() : collect(),
            'similar'    => MarketplaceListing::visibleTo($me, browse: true)->where('category', $listing->category)->where('marketplace_listings.id', '!=', $listing->id)->with('images')->latest()->limit(8)->get(),
            'more'       => MarketplaceListing::visibleTo($me, browse: true)->where('user_id', $listing->user_id)->where('marketplace_listings.id', '!=', $listing->id)->with('images')->latest()->limit(4)->get(),
        ]);
    }

    private function rules(bool $creating): array
    {
        return [
            'title'            => [$creating ? 'required' : 'sometimes', 'string', 'max:100'],
            'description'      => 'nullable|string|max:3000',
            'category'         => [$creating ? 'required' : 'sometimes', Rule::in(array_keys(self::CATEGORIES))],
            'price'            => [$creating ? 'required' : 'sometimes', 'numeric', 'min:0', 'max:999999999'],
            'price_negotiable' => 'sometimes|boolean',
            'condition'        => ['nullable', Rule::in(array_keys(self::CONDITIONS))],
            'location_name'    => 'nullable|string|max:100',
            'group_id'         => 'nullable|integer|exists:groups,id',
            'images'           => [$creating ? 'required' : 'nullable', 'array', 'max:10'],
            // Photos, et une vidéo courte : seules ses premières secondes sont gardées
            // (voir config('media.listing_video')), le vendeur n'a aucun montage à faire.
            // Chaque type garde sa propre limite : une photo reste plafonnée à 10 Mo,
            // seule la vidéo bénéficie d'une taille d'envoi plus large.
            'images.*'         => ['file', 'mimes:jpg,jpeg,png,webp,gif,mp4,mov,webm', $this->tailleMediaAnnonce()],
        ];
    }

    private function assertGroupAllowed(?int $groupId): void
    {
        if ($groupId === null) return;
        $group = Group::find($groupId);
        abort_unless($group && !$group->is_banned && $group->isMember(Auth::id()), 403, 'Vous devez être membre de ce groupe pour y publier une annonce.');
    }

    /** Limite de taille à l'envoi : 10 Mo par photo, config('media.listing_video.max_upload') pour la vidéo. */
    private function tailleMediaAnnonce(): \Closure
    {
        return function (string $attribut, $fichier, \Closure $refuser) {
            if (! $fichier instanceof \Illuminate\Http\UploadedFile) return;

            $estVideo = str_starts_with((string) $fichier->getMimeType(), 'video/');
            $maxMo    = $estVideo ? (int) config('media.listing_video.max_upload', 60) : 10;

            if ($fichier->getSize() > $maxMo * 1024 * 1024) {
                $refuser($estVideo
                    ? "La vidéo ne doit pas dépasser {$maxMo} Mo."
                    : "Chaque photo ne doit pas dépasser {$maxMo} Mo.");
            }
        };
    }

    private function storeImages(MarketplaceListing $listing, array $files, int $startOrder = 0): void
    {
        $dossier = 'marketplace/'.date('Y/m');
        $videoDejaPresente = $listing->images()->where('type', 'video')->exists();

        foreach (array_values($files) as $i => $fichier) {
            if (str_starts_with((string) $fichier->getMimeType(), 'video/')) {
                // Une seule vidéo par annonce : au-delà, le fichier est simplement ignoré.
                if ($videoDejaPresente) continue;
                $media = $this->storeListingVideo($listing, $fichier, $dossier, $startOrder + $i);
                $videoDejaPresente = $media !== null;
                continue;
            }

            $listing->images()->create([
                'type'       => 'image',
                'path'       => app(\App\Services\ImageProcessor::class)->storePath($fichier, $dossier, 'listing'),
                'sort_order' => $startOrder + $i,
            ]);
        }
    }

    /**
     * Enregistre une vidéo d'annonce, coupée aux premières secondes autorisées.
     *
     * C'est l'application qui simplifie : quelle que soit la vidéo envoyée, seul le
     * début est conservé, converti en MP4 lisible partout, avec une image d'aperçu.
     * Sans ffmpeg, la vidéo est refusée plutôt qu'enregistrée telle quelle.
     */
    private function storeListingVideo(MarketplaceListing $listing, $fichier, string $dossier, int $ordre): ?\App\Models\MarketplaceImage
    {
        $video = app(\App\Services\VideoProcessor::class);
        if (! $video->available()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'images' => "Les vidéos ne sont pas acceptées pour l'instant. Envoyez des photos.",
            ]);
        }

        $secondes = (int) config('media.listing_video.max_seconds', 15);
        $source   = $fichier->getRealPath();
        $infos    = $video->probe($source);

        $sortie = tempnam(sys_get_temp_dir(), 'annonce_').'.mp4';
        $apercu = tempnam(sys_get_temp_dir(), 'apercu_').'.jpg';

        try {
            $video->trim($source, $sortie, $infos, $secondes);
            $duree = min($secondes, $infos['duration'] ?? $secondes);
            $video->poster($sortie, $apercu, $duree);

            $disque  = \Illuminate\Support\Facades\Storage::disk(media_disk());
            $base    = $dossier.'/'.\Illuminate\Support\Str::random(32);
            $cheminV = $base.'.mp4';
            $cheminA = $base.'.jpg';

            $disque->put($cheminV, file_get_contents($sortie));
            if (is_file($apercu) && filesize($apercu) > 0) $disque->put($cheminA, file_get_contents($apercu));
            else $cheminA = null;

            return $listing->images()->create([
                'type'       => 'video',
                'path'       => $cheminV,
                'thumbnail'  => $cheminA,
                'duration'   => $duree,
                'sort_order' => $ordre,
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            throw \Illuminate\Validation\ValidationException::withMessages([
                'images' => "Cette vidéo n'a pas pu être préparée. Essayez un autre fichier.",
            ]);
        } finally {
            @unlink($sortie);
            @unlink($apercu);
        }
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules(true));
        $this->assertGroupAllowed($data['group_id'] ?? null);
        unset($data['images']);
        $data['price_negotiable'] = $request->boolean('price_negotiable');

        $listing = DB::transaction(function () use ($request, $data) {
            $l = Auth::user()->marketplaceListings()->create($data + ['status' => 'active']);
            $this->storeImages($l, $request->file('images', []));
            return $l;
        });
        // Une annonce n'est plus poussée dans le fil d'actualité : elle vit sur Marketplace ; seul un boost la fait paraître dans le fil.
        return response()->json(['listing_id' => $listing->id], 201);
    }

    public function update(Request $request, MarketplaceListing $listing)
    {
        abort_unless($listing->user_id === Auth::id(), 403);
        $data = $request->validate($this->rules(false) + [
            'status'          => ['sometimes', Rule::in(array_keys(MarketplaceListing::STATUSES))],
            'remove_images'   => 'nullable|array',
            'remove_images.*' => 'integer',
        ]);
        if (array_key_exists('group_id', $data) && (int) $data['group_id'] !== (int) $listing->group_id) {
            $this->assertGroupAllowed($data['group_id']);
        }

        $removeIds = $listing->images()->whereIn('id', $data['remove_images'] ?? [])->pluck('id')->all();
        $newFiles = $request->file('images', []);
        $remaining = $listing->images()->count() - count($removeIds) + count($newFiles);
        abort_if($remaining < 1, 422, 'Une annonce doit garder au moins une photo.');
        abort_if($remaining > 10, 422, 'Dix photos au maximum.');

        $status = $data['status'] ?? null;
        unset($data['images'], $data['remove_images'], $data['status']);
        if ($request->has('price_negotiable')) $data['price_negotiable'] = $request->boolean('price_negotiable');

        $retires = [];
        DB::transaction(function () use ($listing, $data, $removeIds, $newFiles, &$retires) {
            $listing->update($data);
            foreach ($listing->images()->whereIn('id', $removeIds)->get() as $img) {
                $retires[] = $img->path;
                $img->delete();
            }
            $this->storeImages($listing, $newFiles, (int) $listing->images()->max('sort_order') + 1);
        });
        // Les fichiers retirés ne sont effacés qu'une fois les nouveaux bien enregistrés
        if ($retires) Storage::disk(media_disk())->delete($retires);
        if ($status && $status !== $listing->status) {
            $this->offers->setStatus($listing, $status);
        }
        return response()->json(['success' => true, 'listing_id' => $listing->id]);
    }

    /** Marquer réservé / vendu / en ligne / archivé. */
    public function setStatus(Request $request, MarketplaceListing $listing)
    {
        abort_unless($listing->user_id === Auth::id(), 403);
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(MarketplaceListing::STATUSES))], 'buyer_id' => 'nullable|integer']);
        $buyerId = $data['buyer_id'] ?? null;
        if ($buyerId !== null) {
            $buyer = \App\Models\User::find($buyerId);
            abort_unless($buyer && $buyer->id !== $listing->user_id && (
                MarketplaceOffer::where('listing_id', $listing->id)->where('buyer_id', $buyerId)->exists()
                || \App\Models\Conversation::where('type', 'private')
                    ->whereHas('participants', fn ($q) => $q->where('users.id', $buyerId))
                    ->whereHas('participants', fn ($q) => $q->where('users.id', $listing->user_id))->exists()
            ), 422, 'Acheteur invalide.');
        }
        $listing = $this->offers->setStatus($listing, $data['status'], $buyerId);
        return response()->json(['status' => $listing->status]);
    }

    public function destroy(MarketplaceListing $listing)
    {
        abort_unless($listing->user_id === Auth::id() || Auth::user()->hasRole(['super-admin', 'admin', 'moderator']), 403);
        abort_if($listing->openOrder(), 422, 'Une vente sécurisée est en cours sur cette annonce : elle ne peut pas être supprimée.');
        $this->offers->closeOpenOffers($listing);
        $listing->delete();
        return response()->json(['deleted' => true]);
    }

    public function save(MarketplaceListing $listing)
    {
        abort_unless(MarketplaceListing::visibleTo(Auth::user())->whereKey($listing->id)->exists(), 404);
        MarketplaceSave::firstOrCreate(['user_id' => Auth::id(), 'listing_id' => $listing->id]);
        $listing->recountSaves();
        return response()->json(['saved' => true, 'saves_count' => $listing->saves_count]);
    }

    public function unsave(MarketplaceListing $listing)
    {
        MarketplaceSave::where(['user_id' => Auth::id(), 'listing_id' => $listing->id])->delete();
        $listing->recountSaves();
        return response()->json(['saved' => false, 'saves_count' => $listing->saves_count]);
    }

    /** Écrire au vendeur : ouvre (ou reprend) la conversation privée avec un premier message. */
    public function contact(Request $request, MarketplaceListing $listing)
    {
        $data = $request->validate(['message' => 'nullable|string|max:1000', 'ouvrir_seulement' => 'nullable|boolean']);
        abort_unless(MarketplaceListing::visibleTo(Auth::user())->whereKey($listing->id)->exists(), 404);
        $conv = $this->offers->contact($listing->load('seller'), Auth::user(), $data['message'] ?? null,
            ! ($data['ouvrir_seulement'] ?? false));
        return response()->json(['conversation_id' => $conv->id, 'url' => route('messages.show', $conv)], 201);
    }

    public function makeOffer(Request $request, MarketplaceListing $listing)
    {
        $data = $request->validate(['amount' => 'required|numeric|min:1|max:999999999', 'message' => 'nullable|string|max:500']);
        abort_unless(MarketplaceListing::visibleTo(Auth::user())->whereKey($listing->id)->exists(), 404);
        $offer = $this->offers->make($listing->load('seller'), Auth::user(), (float) $data['amount'], $data['message'] ?? null);
        return response()->json($offer, 201);
    }

    /** Réponse à une offre : vendeur (accept/decline/counter) ou acheteur (accept/decline d'une contre-offre, withdraw). */
    public function respondOffer(Request $request, MarketplaceOffer $offer)
    {
        $data = $request->validate([
            'action'         => 'required|in:accept,decline,counter,withdraw',
            'counter_amount' => 'nullable|numeric|min:1|max:999999999',
            'message'        => 'nullable|string|max:500',
        ]);
        $offer->load('listing.seller', 'buyer');
        $updated = $this->offers->respond($offer, Auth::user(), $data['action'], isset($data['counter_amount']) ? (float) $data['counter_amount'] : null, $data['message'] ?? null);
        return response()->json(['status' => $updated->status, 'listing_status' => $updated->listing->status, 'amount' => $updated->amount, 'counter_amount' => $updated->counter_amount]);
    }
}
