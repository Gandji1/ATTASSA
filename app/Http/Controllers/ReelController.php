<?php
namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Post;
use App\Jobs\ComposeReelJob;
use App\Models\Reel;
use App\Models\ReelDraft;
use App\Models\Sound;
use App\Models\User;
use App\Services\ReelComposer;
use App\Services\ReelService;
use App\Services\FeedService;
use App\Services\PostService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ReelController extends Controller
{
    /** Fil des reels visibles par le membre (confidentialité, blocages, comptes masqués), le plus récent d'abord. */
    public function index(Request $request, FeedService $feed)
    {
        if (! Auth::check()) return redirect()->route('visiteur.videos');
        $me = Auth::user();
        $tab = in_array($request->query('tab'), ['friends', 'mine'], true) ? $request->query('tab') : 'all';

        $q = Reel::visibleTo($me)->inFeed()->with(['user', 'originalReel.user', 'replyComment.user', 'sound' => fn ($q) => $q->withUses(), 'post' => fn ($p) => $p->forViewer($me)->with(['user', 'media', 'postable'])])
            ->withCount(['remixes', 'duets', 'stitches', 'replies'])->withCreationsTotal();
        if ($tab === 'mine') $q->where('reels.user_id', $me->id);
        else {
            $q->whereNotIn('reels.post_id', fn ($h) => $h->select('post_id')->from('hidden_posts')->where('user_id', $me->id))
              ->whereNotIn('reels.user_id', fn ($m) => $m->select('muted_user_id')->from('muted_users')->where('user_id', $me->id));
            if ($tab === 'friends') $q->whereIn('reels.user_id', User::friendIdsOf($me->id));
        }
        if ($tab === 'all') {
            // « Pour vous » : comme le fil, les reels viraux et les nouveaux s'entrelacent ; les déjà vus reculent
            $ranker = \App\Services\Ranking\EngagementRanker::class;
            $q->orderByRaw($ranker::orderSql(
                hot: 'COALESCE((SELECT p.hot_score FROM posts p WHERE p.id = reels.post_id), 0)',
                age: 'GREATEST('.\App\Support\Sql::ageHours('reels.created_at').', 0)',
                circle: 'reels.user_id IN ('.($feed->friendIds($me)->merge($feed->followingIds($me))->unique()->map(fn ($i) => (int) $i)->implode(',') ?: '0').')',
                top: 'reels.user_id = '.(int) $me->id.' AND '.\App\Support\Sql::ageHours('reels.created_at').' < 1',
                seen: $ranker::seenSql('reels.post_id', $me->id),
                id: 'reels.id',
            ))->orderByDesc('reels.id');
        } else {
            $q->latest('reels.created_at');
        }
        $reels = $q->paginate(8)->withQueryString();
        $feed->decorateCollection($reels->getCollection()->pluck('post')->filter(), $me);

        // Une annonce vidéo s'intercale entre deux reels, seulement quand la page contient des reels populaires
        $ads = app(\App\Services\Ads\AdService::class);
        $sponsored = $tab === 'all' && $reels->getCollection()->contains(fn ($r) => $r->post && $ads->isPopularVideo($r->post))
            ? $ads->pickForVideo($me, null, 'reel') : null;

        // Montages en cours (ou échoués) de ce membre : visibles de lui seul
        $drafts = ReelDraft::where('user_id', $me->id)->whereIn('status', ['processing', 'failed'])->where('created_at', '>=', now()->subDay())->latest()->get();

        return view('reels.index', ['reels' => $reels, 'tab' => $tab, 'sponsored' => $sponsored, 'drafts' => $drafts, 'quotes' => $this->replyQuotes($me, $reels->getCollection())]);
    }

    public function show(Reel $reel, FeedService $feed)
    {
        if (! Auth::check()) return app(\App\Http\Controllers\VisiteurController::class)->reel($reel);
        $me = Auth::user();
        abort_unless($reel->post && $me->can('view', $reel->post), 404);
        if ($reel->from_post) return redirect()->route('posts.show', $reel->post_id);   // vidéo de publication ordinaire : sa page est celle de la publication
        $reel->load(['user', 'originalReel.user', 'replyComment.user', 'sound' => fn ($q) => $q->withUses(), 'post' => fn ($p) => $p->forViewer($me)->with(['user', 'media', 'postable'])])->loadCount(['remixes', 'duets', 'stitches', 'replies']);
        $reel->setAttribute('creations_total', Reel::where('original_reel_id', $reel->id)->orWhere('root_reel_id', $reel->id)->count());
        abort_unless($reel->post, 404); // masquée par le membre
        $feed->decorateCollection(collect([$reel->post]), $me);
        $remixes = Reel::visibleTo($me)->where('original_reel_id', $reel->id)->with('user')->latest()->limit(24)->get();

        $quotes = $this->replyQuotes($me, collect([$reel]));
        return view('reels.show', compact('reel', 'remixes', 'quotes'));
    }

    /**
     * Pour les reels qui répondent à un commentaire : la citation (auteur + texte) à afficher. Si le commentaire existe encore, elle n'est montrée
     * que si le membre peut voir la publication et ce commentaire (blocages, comptes masqués) ; s'il a été supprimé, la citation conservée à la
     * publication de la réponse reste affichée (sans lien). Clé : id du reel.
     * @return array<int,array{name:string,text:string,url:?string}>
     */
    private function replyQuotes(User $me, $reels): array
    {
        $out = [];
        foreach ($reels as $r) {
            if ($r->remix_type !== 'reply') continue;
            $c = $r->replyComment;
            if ($c && $c->user) {
                $post = Post::find($c->post_id);
                if (! $post || Comment::visibleTo($me, $post)->whereKey($c->id)->doesntExist()) continue;
                $orig = $r->originalReel;
                if ($post->type === 'reel') {
                    if (! $orig || Reel::visibleTo($me)->whereKey($orig->id)->doesntExist()) continue;
                    $url = route('reels.show', $orig);
                } else {
                    if (! $me->can('view', $post)) continue;
                    $url = route('posts.show', $post);
                }
                $out[$r->id] = ['name' => $c->user->full_name, 'text' => \Illuminate\Support\Str::limit(trim((string) $c->content) ?: 'GIF', 160), 'url' => $url];
            } elseif ($r->reply_quote_name && $r->reply_quote_text) {
                $out[$r->id] = ['name' => $r->reply_quote_name, 'text' => \Illuminate\Support\Str::limit($r->reply_quote_text, 160), 'url' => null];
            }
        }
        return $out;
    }

    /**
     * Photo de profil de l'auteur d'un commentaire, servie depuis notre propre domaine : le studio la dessine dans la bulle incrustée
     * sur la vidéo, et le navigateur interdit de lire les pixels d'une image venue d'un autre domaine. 404 → le studio dessine l'initiale.
     */
    public function replyAvatar(Comment $comment, ReelService $reels)
    {
        [$comment] = $reels->replyTarget(Auth::user(), $comment->id);
        $path = $comment->user?->avatar;
        $disk = Storage::disk(media_disk());
        abort_if(! $path || preg_match('#^https?://#i', $path) || ! $disk->exists($path), 404);
        $mime = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'][strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? 'image/jpeg';
        return response($disk->get($path), 200, ['Content-Type' => $mime, 'Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }

    /**
     * L'original d'un duo, d'un collage ou d'un son : un reel (?of=ID) ou une vidéo de publication ordinaire (?post=ID, fiche créée à la demande).
     * Renvoie [reel, null] ou [null, raison lisible par le membre].
     * @return array{0:?Reel,1:?string}
     */
    private function originalFromRequest(Request $request, User $me): array
    {
        if ($request->filled('post')) {
            $post = \App\Models\Post::visibleTo($me)->with('media')->find((int) $request->query('post'));
            if (! $post) return [null, "Cette vidéo n'est plus disponible ou vous n'avez pas le droit de la voir."];
            if ($post->shared_post_id || ! ($post->media->contains('type', 'video') || $post->media->contains('type', 'audio'))) return [null, "Cette publication ne contient ni vidéo ni audio."];
            if (! $post->allow_download && $post->user_id !== $me->id) return [null, "L'auteur n'autorise pas la création de vidéos à partir de la sienne."];
            try {
                return [app(ReelService::class)->adopt($post)->load('user', 'sound'), null];
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                return [null, $e->getMessage() ?: "Cette vidéo ne peut pas servir d'original."];
            }
        }
        if (! $request->filled('of')) return [null, "Aucune vidéo d'origine n'a été indiquée."];
        $reel = Reel::visibleTo($me)->with('user', 'sound')->find((int) $request->query('of'));
        return $reel ? [$reel, null] : [null, "Cette vidéo n'est plus disponible ou vous n'avez pas le droit de la voir."];
    }

    /** Refus d'ouvrir le studio : message clair au membre (jamais une page 404) et trace dans les journaux du serveur avec la raison exacte. */
    private function refuseStudio(Request $request, string $raison, array $contexte = [])
    {
        error_log('[studio] refus : '.$raison.' — '.json_encode(['membre' => Auth::id(), 'adresse' => $request->getRequestUri()] + $contexte, JSON_UNESCAPED_UNICODE));
        $retour = url()->previous();
        $cible = ($retour && ! str_contains($retour, '/reels/create')) ? $retour : route('reels.index');
        return redirect()->to($cible)->with('error', $raison);
    }

    /**
     * Toutes les créations faites à partir d'une vidéo (duos, collages, vidéos avec son son, réponses) : l'auteur comme n'importe quel
     * membre peut les parcourir (celles que le membre a le droit de voir). ?type=duet|stitch|sound|reply filtre.
     */
    public function creations(Request $request, Reel $reel)
    {
        $me = Auth::user();
        abort_unless($reel->post && $me->can('view', $reel->post), 404);
        $type = in_array($request->query('type'), ['duet', 'stitch', 'sound', 'reply'], true) ? $request->query('type') : null;
        $base = Reel::creationsOf($reel, $me);
        $counts = (clone $base)->reorder()->selectRaw('reels.remix_type as t, count(*) as n')->groupBy('reels.remix_type')->pluck('n', 't');
        $list = (clone $base)->when($type, fn ($q) => $q->where('reels.remix_type', $type))->with(['user', 'post'])->latest('reels.id')->paginate(18)->withQueryString();
        return view('reels.creations', ['reel' => $reel->load('user'), 'list' => $list, 'type' => $type, 'counts' => $counts, 'total' => (int) $counts->sum(), 'isOwner' => $reel->user_id === $me->id]);
    }

    /**
     * Studio de création : reel ordinaire, ou à partir d'un autre reel — duo (?mode=duet&of=ID), collage (?mode=stitch&of=ID),
     * son d'un reel (?mode=sound&sound=ID). L'ancien ?remix=ID reste accepté (reel ordinaire crédité à l'original).
     */
    public function create(Request $request)
    {
        $me = Auth::user();
        $mode = in_array($request->query('mode'), ['duet', 'stitch', 'sound'], true) ? $request->query('mode') : 'normal';
        $original = $sound = $reply = null;
        if ($request->query('mode') === 'reply') {
            // Réponse par vidéo à un commentaire : studio d'un reel ordinaire, avec la bulle du commentaire posée sur la vidéo
            [$comment, $reel] = app(ReelService::class)->replyTarget($me, (int) $request->query('comment'));
            $reply = ['id' => $comment->id, 'name' => $comment->user->full_name, 'text' => \Illuminate\Support\Str::limit(trim((string) $comment->content) ?: 'GIF', 200), 'reelAuthor' => $comment->post->user?->full_name ?? 'un membre',
                'avatar' => route('reels.reply-avatar', $comment, false), 'initial' => mb_strtoupper(mb_substr($comment->user->full_name, 0, 1))];
        } elseif ($mode === 'duet' || $mode === 'stitch') {
            [$original, $raison] = $this->originalFromRequest($request, $me);
            if (! $original) return $this->refuseStudio($request, $raison);
            if (! $original->allowsFor($me, $mode)) return $this->refuseStudio($request, $mode === 'duet' ? "L'auteur n'autorise pas les duos sur cette vidéo." : "L'auteur n'autorise pas les collages sur cette vidéo.", ['reel' => $original->id]);
        } elseif ($mode === 'sound') {
            if ($request->filled('post') || $request->filled('of')) {
                // Le son d'une vidéo (reel ou vidéo de publication ordinaire)
                [$src, $raison] = $this->originalFromRequest($request, $me);
                if (! $src) return $this->refuseStudio($request, $raison);
                if (! $src->allowsFor($me, 'sound')) return $this->refuseStudio($request, "L'auteur n'autorise pas l'utilisation du son de cette vidéo.", ['reel' => $src->id]);
                if (! $src->sound_id) return $this->refuseStudio($request, "Cette vidéo n'a pas de son à utiliser.", ['reel' => $src->id]);
                $request->query->set('sound', $src->sound_id);
            }
            $sound = Sound::with(['user', 'sourceReel'])->withUses()->find((int) $request->query('sound'));
            if (! $sound) return $this->refuseStudio($request, "Ce son n'existe plus.");
            if (! $sound->usableBy($me)) return $this->refuseStudio($request, "Ce son n'est pas disponible : il est privé, en cours de préparation, ou son auteur ne l'autorise pas.", ['son' => $sound->id, 'statut' => $sound->status, 'visibilite' => $sound->visibility]);
        } elseif ($id = $request->query('remix')) {
            $original = Reel::visibleTo($me)->with('user', 'sound')->find((int) $id);
            if (! $original) return $this->refuseStudio($request, "Cette vidéo n'est plus disponible ou vous n'avez pas le droit de la voir.");
            if (! $original->allowsFor($me, 'normal')) return $this->refuseStudio($request, "L'auteur n'autorise pas la création de vidéos à partir de la sienne.", ['reel' => $original->id]);
            // Une vidéo qui a un son : la création reprend ce son (il joue pendant qu'on filme et reste sur la vidéo)
            if ($original->sound && $original->allowsFor($me, 'sound') && $original->sound->usableBy($me)) {
                return redirect()->route('reels.create', ['mode' => 'sound', 'sound' => $original->sound_id]);
            }
        }
        return view('reels.create', [
            'mode' => $mode, 'remixOf' => $mode === 'normal' ? $original : null, 'original' => in_array($mode, ['duet', 'stitch'], true) ? $original : null, 'sound' => $sound,
            'filters' => array_keys(ReelComposer::FILTERS), 'speeds' => ReelComposer::SPEEDS, 'reply' => $reply,
        ]);
    }

    /** Publication d'un reel. Un reel « simple » (sans effet) naît tout de suite ; duo, collage, son et effets passent par un montage en tâche de fond. */
    public function store(Request $request, ReelService $reels)
    {
        $me = Auth::user();
        $mode = in_array($request->input('mode'), ['duet', 'stitch', 'sound'], true) ? $request->input('mode') : 'normal';
        // Plusieurs vidéos et photos à enchaîner : toujours un montage
        $suite = $request->hasFile('clips');
        $plain = ! $suite && $mode === 'normal' && ! $request->filled('sound_id') && ! $this->hasEffects($request);
        // (une réponse par vidéo ordinaire sans effet reste une publication directe)

        $data = $request->validate([
            'video'            => 'required_without:clips|file|mimes:mp4,mov,webm|max:1024000', // 1000 Mo
            // Plusieurs vidéos et photos, dans l'ordre où elles s'enchaînent ; extrait gardé (vidéo) ou temps d'affichage (photo)
            'clips'            => 'nullable|array|max:'.ReelComposer::MAX_CLIPS,
            'clips.*'          => 'file|mimes:mp4,mov,webm,jpg,jpeg,png,webp|max:1024000',
            'clip_start'       => 'nullable|array', 'clip_start.*' => 'numeric|min:0|max:86400',
            'clip_end'         => 'nullable|array', 'clip_end.*'   => 'numeric|min:0|max:86400',
            'thumbnail'        => 'nullable|image|max:2048',
            'content'          => 'nullable|string|max:2000',
            'audio_name'       => 'nullable|string|max:255',
            'audio_artist'     => 'nullable|string|max:255',
            'duration'         => [$plain ? 'required' : 'nullable', 'integer', 'min:1', 'max:'.ReelComposer::MAX_SECONDS], // 3 minutes maximum
            'privacy'          => 'nullable|in:public,friends,only_me',
            'allow_remix'      => 'nullable|boolean',
            'allow_duet'       => 'nullable|boolean',
            'allow_stitch'     => 'nullable|boolean',
            'allow_sound'      => 'nullable|boolean',
            'allow_download'   => 'nullable|boolean',
            'trim_start'       => 'nullable|numeric|min:0|max:86400',
            'trim_end'         => 'nullable|numeric|gt:trim_start|max:86400',
            'original_reel_id' => 'nullable|integer|exists:reels,id',
            'mode'             => 'nullable|in:normal,duet,stitch,sound',
            'sound_id'         => 'nullable|integer|exists:sounds,id',
            'reply_comment_id' => 'nullable|integer|exists:comments,id',
            'layout'           => 'nullable|in:'.implode(',', ReelComposer::LAYOUTS),
            'filter'           => 'nullable|in:'.implode(',', array_keys(ReelComposer::FILTERS)),
            'speed'            => 'nullable|numeric|in:'.implode(',', ReelComposer::SPEEDS),
            'mirror'           => 'nullable|boolean',
            'vol_own'          => 'nullable|integer|min:0|max:200',
            'vol_other'        => 'nullable|integer|min:0|max:200',
            'stitch_start'     => 'nullable|numeric|min:0|max:86400',
            'stitch_end'       => 'nullable|numeric|gt:stitch_start|max:86400',
            'sound_start'      => 'nullable|numeric|min:0|max:86400',
            // Textes et autocollants : une image PNG transparente par élément + sa plage d'affichage (en % de la partie du membre)
            'ov_img'           => 'nullable|array|max:'.ReelComposer::MAX_OVERLAYS,
            'ov_img.*'         => 'file|mimes:png|max:4096',
            'ov_start'         => 'nullable|array',
            'ov_start.*'       => 'numeric|min:0|max:100',
            'ov_end'           => 'nullable|array',
            'ov_end.*'         => 'numeric|min:0|max:100',
            // Position du centre de chaque image (en % de la vidéo) et animations (entrée, mouvement continu, sortie)
            'ov_cx'            => 'nullable|array', 'ov_cx.*' => 'numeric|min:0|max:100',
            'ov_cy'            => 'nullable|array', 'ov_cy.*' => 'numeric|min:0|max:100',
            'ov_in'            => 'nullable|array', 'ov_in.*' => 'in:'.implode(',', ReelComposer::ANIM_IN),
            'ov_out'           => 'nullable|array', 'ov_out.*' => 'in:'.implode(',', ReelComposer::ANIM_OUT),
            'ov_loop'          => 'nullable|array', 'ov_loop.*' => 'in:'.implode(',', ReelComposer::ANIM_LOOP),
            'quality'          => 'nullable|in:'.implode(',', array_keys(ReelComposer::QUALITIES)),
            'video_quality'    => 'nullable|in:standard,'.implode(',', array_keys(config('media.video.qualites'))),
            'orientation'      => 'nullable|in:portrait,landscape',
            'motion'           => 'nullable|in:'.implode(',', ReelComposer::MOTIONS),
            'voice'            => 'nullable|in:'.implode(',', ReelComposer::VOICES),
            'transition'       => 'nullable|in:'.implode(',', ReelComposer::TRANSITIONS),
            'fade_io'          => 'nullable|boolean',
            'kenburns'         => 'nullable|boolean',
        ]);

        $original = $sound = $replyTo = null;
        if (! empty($data['reply_comment_id'])) {
            // Réponse par vidéo : pas un remix (la vidéo d'origine n'est pas reprise), donc pas besoin que l'auteur autorise les remix
            abort_unless($mode === 'normal' && empty($data['sound_id']), 422, 'Une réponse par vidéo ne se combine pas avec un duo, un collage ou un son.');
            [$replyTo, $original] = app(ReelService::class)->replyTarget($me, (int) $data['reply_comment_id']);
        } elseif (! empty($data['original_reel_id'])) {
            $original = Reel::visibleTo($me)->find($data['original_reel_id']);
            abort_unless($original && $original->allowsFor($me, $mode), 422, $mode === 'normal' ? 'Ce reel ne peut pas être remixé.' : 'Ce reel n\'autorise pas cette forme de remix.');
        }
        if (in_array($mode, ['duet', 'stitch'], true)) abort_unless($original, 422, 'Choisissez le reel d\'origine.');
        if ($mode === 'stitch') {
            $span = (float) ($data['stitch_end'] ?? 0) - (float) ($data['stitch_start'] ?? 0);
            abort_unless(isset($data['stitch_start'], $data['stitch_end']) && $span >= 0.5 && $span <= ReelComposer::STITCH_MAX + 0.05, 422, 'Gardez entre 1 et 5 secondes de la vidéo d\'origine.');
        }
        if ($mode === 'sound' || ! empty($data['sound_id'])) {
            $sound = Sound::with('sourceReel')->find($data['sound_id'] ?? 0);
            abort_unless($sound && $sound->usableBy($me), 422, 'Ce son ne peut pas être utilisé.');
            $mode = 'sound';
            // Le reel d'origine du son est crédité, sauf s'il a été supprimé
            $original ??= $sound->sourceReel;
        }

        $flags = [
            'allow_remix' => $request->boolean('allow_remix', true), 'allow_duet' => $request->boolean('allow_duet', true),
            'allow_stitch' => $request->boolean('allow_stitch', true), 'allow_sound' => $request->boolean('allow_sound', true),
            'allow_download' => $request->boolean('allow_download', true),
        ];

        // Reel simple : publication immédiate (la découpe éventuelle est faite en tâche de fond sur la vidéo publiée)
        if ($plain) {
            $reel = $reels->publish($me, $flags + [
                'content' => $data['content'] ?? null, 'privacy' => $data['privacy'] ?? 'public', 'duration' => $data['duration'],
                'audio_name' => $data['audio_name'] ?? null, 'audio_artist' => $data['audio_artist'] ?? null,
                'trim_start' => $data['trim_start'] ?? null, 'trim_end' => $data['trim_end'] ?? null,
                'video_quality' => $data['video_quality'] ?? null,
            ], $request->file('video'), $request->file('thumbnail'), $original, $replyTo ? 'reply' : null, null, $replyTo);
            return response()->json(['reel_id' => $reel->id, 'url' => route('reels.show', $reel)], 201);
        }

        // Montage : la vidéo envoyée est mise de côté, l'assemblage se fait en file « media »
        $sequence = [];
        if ($suite) {
            $fichiers = $request->file('clips');
            abort_if(array_sum(array_map(fn ($f) => $f->getSize(), $fichiers)) > 1000 * 1024 * 1024, 422, 'L\'ensemble dépasse 1000 Mo : retirez une vidéo ou raccourcissez-la.');
            foreach ($fichiers as $i => $f) {
                $photo = str_starts_with((string) $f->getMimeType(), 'image/');
                // Les photos sont redressées (orientation du téléphone), réduites et débarrassées de leurs métadonnées
                $chemin = $photo ? app(\App\Services\ImageProcessor::class)->storePath($f, 'reel-drafts/'.date('Y/m')) : $f->store('reel-drafts/'.date('Y/m'), media_disk());
                $sequence[] = ['path' => $chemin, 'photo' => $photo,
                    'start' => isset($data['clip_start'][$i]) ? (float) $data['clip_start'][$i] : null, 'end' => isset($data['clip_end'][$i]) ? (float) $data['clip_end'][$i] : null];
            }
        }
        $clip = $sequence ? $sequence[0]['path'] : $request->file('video')->store('reel-drafts/'.date('Y/m'), media_disk());
        $overlays = [];
        foreach (array_values($request->file('ov_img', [])) as $i => $img) {
            $a = (float) ($data['ov_start'][$i] ?? 0);
            $b = (float) ($data['ov_end'][$i] ?? 100);
            $overlays[] = ['path' => $img->store('reel-drafts/'.date('Y/m'), media_disk()), 'a' => $a, 'b' => max($b, $a + 1),
                'cx' => isset($data['ov_cx'][$i]) ? (float) $data['ov_cx'][$i] : null, 'cy' => isset($data['ov_cy'][$i]) ? (float) $data['ov_cy'][$i] : null,
                'in' => $data['ov_in'][$i] ?? 'none', 'out' => $data['ov_out'][$i] ?? 'none', 'loop' => $data['ov_loop'][$i] ?? 'none'];
        }
        $draft = ReelDraft::create([
            'user_id' => $me->id, 'mode' => $mode, 'original_reel_id' => $original?->id, 'sound_id' => $sound?->id, 'clip_path' => $clip,
            'params' => $flags + [
                'content' => $data['content'] ?? null, 'privacy' => $data['privacy'] ?? 'public',
                'audio_name' => $data['audio_name'] ?? null, 'audio_artist' => $data['audio_artist'] ?? null,
                'trim_start' => $data['trim_start'] ?? null, 'trim_end' => $data['trim_end'] ?? null,
                'layout' => $data['layout'] ?? 'side', 'filter' => $data['filter'] ?? 'none', 'speed' => (float) ($data['speed'] ?? 1), 'mirror' => $request->boolean('mirror'),
                'vol_own' => ($data['vol_own'] ?? 100) / 100, 'vol_other' => ($data['vol_other'] ?? 100) / 100,
                'stitch_start' => $data['stitch_start'] ?? null, 'stitch_end' => $data['stitch_end'] ?? null, 'sound_start' => $data['sound_start'] ?? 0,
                'overlays' => $overlays, 'reply_comment_id' => $replyTo?->id, 'sequence' => $sequence,
                'video_quality' => $data['video_quality'] ?? null,
                'quality' => $data['quality'] ?? 'hd', 'orientation' => $data['orientation'] ?? 'portrait', 'motion' => $data['motion'] ?? 'none', 'voice' => $data['voice'] ?? 'none', 'transition' => $data['transition'] ?? 'none', 'fade_io' => $request->boolean('fade_io'), 'kenburns' => $request->boolean('kenburns'),
            ],
        ]);
        ComposeReelJob::dispatch($draft->id);

        return response()->json(['draft_id' => $draft->id, 'url' => route('reels.draft', $draft), 'status_url' => route('reels.draft.status', $draft)], 202);
    }

    /** Un montage demande-t-il autre chose qu'une publication directe ? (filtre, vitesse, miroir, volume de la voix, texte ou autocollants) */
    private function hasEffects(Request $r): bool
    {
        return ($r->filled('filter') && $r->input('filter') !== 'none')
            || ($r->filled('speed') && (float) $r->input('speed') !== 1.0)
            || $r->boolean('mirror')
            || ($r->filled('vol_own') && (int) $r->input('vol_own') !== 100)
            || $r->hasFile('ov_img')
            || $r->boolean('fade_io') || $r->boolean('kenburns')
            || ($r->filled('motion') && $r->input('motion') !== 'none') || ($r->filled('voice') && $r->input('voice') !== 'none')
            || $this->exceedsQuality($r);
    }

    /** Qualité HD choisie alors que la vidéo est plus grande : il faut la réduire, donc passer par le montage. */
    private function exceedsQuality(Request $r): bool
    {
        if ($r->input('quality') !== 'hd' || ! $r->hasFile('video') || ! $r->file('video')->isValid()) return false;
        try {
            $h = (int) (app(\App\Services\VideoProcessor::class)->probe($r->file('video')->getRealPath())['height'] ?? 0);
        } catch (\Throwable) { return false; }
        return $h > ReelComposer::QUALITIES['hd'] + 8;
    }

    /** Page d'attente d'un montage (suivie par le navigateur jusqu'à la publication). */
    public function draft(ReelDraft $draft)
    {
        abort_unless($draft->user_id === Auth::id(), 404);
        return view('reels.draft', ['draft' => $draft]);
    }

    public function draftStatus(ReelDraft $draft)
    {
        abort_unless($draft->user_id === Auth::id(), 404);
        return response()->json([
            'status' => $draft->status, 'error' => $draft->error,
            'url' => $draft->status === 'done' && $draft->reel_id ? route('reels.show', $draft->reel_id) : null,
        ]);
    }

    /** L'auteur règle ce que les autres peuvent faire de son reel : remix en général, puis duo, collage et son séparément. */
    public function update(Request $request, Reel $reel)
    {
        abort_unless($reel->user_id === Auth::id(), 403);
        $data = $request->validate([
            'allow_remix' => 'sometimes|boolean', 'allow_duet' => 'sometimes|boolean', 'allow_stitch' => 'sometimes|boolean', 'allow_sound' => 'sometimes|boolean',
        ]);
        abort_if(! $data, 422, 'Aucun réglage reçu.');
        $reel->update($data);
        return response()->json($reel->only(['allow_remix', 'allow_duet', 'allow_stitch', 'allow_sound']));
    }

    /** Compteur de vues (compatibilité) : même règle que /posts/{post}/view. */
    public function view(Reel $reel)
    {
        abort_unless($reel->post && Auth::user()->can('view', $reel->post), 404);
        app(\App\Services\ViewCounter::class)->register($reel, Auth::user(), 'reel');
        return response()->json(['views_count' => $reel->fresh()->views_count]);
    }

    public function destroy(Reel $reel)
    {
        $me = Auth::user();
        abort_unless($reel->post ? $me->can('delete', $reel->post) : $reel->user_id === $me->id, 403);
        $orphan = null;
        DB::transaction(function () use ($reel, &$orphan) {
            $post = $reel->post;
            // La copie en qualité d'origine de la vidéo disparaît avec le reel
            $origines = $post ? $post->media()->where('path', $reel->video_path)->pluck('path_origine')->filter()->all() : [];
            \App\Support\Origines::effacer($origines);
            // Le son original d'un reel que plus personne n'utilise disparaît avec lui (sinon il reste, avec ses utilisations)
            $own = Sound::where('source_reel_id', $reel->id)->first();
            if ($own && ! Reel::where('sound_id', $own->id)->where('id', '!=', $reel->id)->exists()) $orphan = $own;
            $reel->delete();            // les remix gardent leur vidéo : original_reel_id passe à NULL
            $post?->delete();
            $orphan?->delete();
        });
        if ($orphan) Storage::disk(media_disk())->delete($orphan->audio_path);
        foreach (array_filter([$reel->video_path, $reel->thumbnail]) as $path) {
            if (! str_starts_with($path, 'http')) Storage::disk(media_disk())->delete($path);
        }
        return response()->json(['deleted' => true]);
    }
}
