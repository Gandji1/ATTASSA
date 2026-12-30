<?php
namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ProfileService;
use App\Services\FriendService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class ProfileController extends Controller
{
    public function __construct(
        private ProfileService $profileService,
        private FriendService  $friendService,
    ) {}

    public function show(string $identifier)
    {
        $profile = $this->findProfile($identifier);
        $viewer  = Auth::user();
        // Visiteur sans compte : page publique en lecture seule
        if (! $viewer) {
            return app(VisiteurController::class)->profile($profile);
        }
        $this->guard($profile, $viewer);
        $data = $this->profileService->getProfileData($profile, $viewer);
        return view('profile.show', $data);
    }

    public function edit()
    {
        return view('profile.edit', ['user' => Auth::user()]);
    }

    public function update(Request $request)
    {
        $user      = Auth::user();
        $validated = $request->validate([
            'first_name'          => 'required|string|max:50',
            'last_name'           => 'required|string|max:50',
            'bio'                 => 'nullable|string|max:101',
            'gender'              => 'nullable|in:male,female,other,prefer_not_to_say',
            'birth_date'          => 'nullable|date|before:today',
            'relationship_status' => 'nullable|string|max:30',
            'website'             => 'nullable|url|max:200',
            'country'             => ['nullable', 'string', \Illuminate\Validation\Rule::in(array_keys(\App\Support\Pays::INDICATIFS))],
            'current_city'        => 'nullable|string|max:100',
            'hometown'            => 'nullable|string|max:100',
            'username'            => ['nullable', 'string', 'max:50', 'regex:/^[a-zA-Z0-9._]+$/', 'unique:users,username,'.$user->id, \Illuminate\Validation\Rule::notIn(\App\Support\MentionGroups::RESERVED)],
        ]);
        $validated['bio'] = app(\App\Services\WordFilterService::class)->apply($validated['bio'] ?? null, 'bio');
        $user->update($validated);
        return response()->json(['success' => true, 'user' => $user->fresh()]);
    }

    /** Centres d'intérêt du membre (au plus 8) : orientent ce qu'on lui montre et, s'il accepte la publicité personnalisée, les boosts qu'il voit. */
    public function updateInterests(Request $request)
    {
        $data = $request->validate(['interests' => 'nullable|array|max:8', 'interests.*' => 'string|in:'.implode(',', array_keys(config('targeting.interests')))]);
        $interests = array_values(array_unique($data['interests'] ?? []));
        Auth::user()->update(['interests' => $interests ?: null]);
        \Illuminate\Support\Facades\Cache::forget('audience-profile:'.Auth::id());
        return response()->json(['interests' => $interests]);
    }

    /**
     * Contenu réservé aux adultes : le membre confirme sa majorité et demande à voir ce type de contenu.
     * Sans cette confirmation, il n'en voit aucun, nulle part.
     */
    public function activerContenuAdulte(Request $request)
    {
        $data = $request->validate(['retour' => 'nullable|string|max:300']);
        Auth::user()->forceFill(['adult_opt_in' => true, 'adult_confirmed_at' => now()])->save();

        $retour = $data['retour'] ?? null;
        $cible = $retour && str_starts_with($retour, url('/')) ? $retour : route('settings.index');

        return $request->expectsJson()
            ? response()->json(['adult_opt_in' => true])
            : redirect($cible)->with('status', 'Les contenus réservés aux adultes sont maintenant visibles pour vous.');
    }

    /** Le membre ne veut plus voir ce type de contenu : il disparaît aussitôt de partout. */
    public function desactiverContenuAdulte(Request $request)
    {
        Auth::user()->forceFill(['adult_opt_in' => false])->save();

        return $request->expectsJson()
            ? response()->json(['adult_opt_in' => false])
            : back()->with('status', 'Les contenus réservés aux adultes ne vous seront plus montrés.');
    }

    /**
     * Mode économie de données : Internet coûte cher. Une fois activé, les vidéos ne partent plus
     * toutes seules, rien n'est préchargé et les images arrivent en miniature.
     */
    public function economieDonnees(Request $request)
    {
        $actif = $request->boolean('actif');
        Auth::user()->forceFill(['data_saver' => $actif])->save();

        return $request->expectsJson()
            ? response()->json(['data_saver' => $actif])
            : back()->with('status', $actif
                ? "Mode économie de données activé : les vidéos ne se lancent plus toutes seules et rien n'est préchargé."
                : 'Mode économie de données désactivé.');
    }

    public function updateAvatar(Request $request)
    {
        $request->validate(['avatar' => 'required|image|max:5120']);
        $user = Auth::user();
        $old = $user->avatar;
        // La nouvelle photo d'abord : si l'envoi échoue, l'ancienne reste en place
        $path = app(\App\Services\ImageProcessor::class)->storePath($request->file('avatar'), 'avatars/'.date('Y/m'), 'avatar');
        $user->update(['avatar' => $path]);
        if ($old && ! str_starts_with($old, 'http')) Storage::disk(media_disk())->delete($old);
        return response()->json(['avatar_url' => $user->avatar_url]);
    }

    public function updateCover(Request $request)
    {
        $request->validate(['cover' => 'required|image|max:10240']);
        $user = Auth::user();
        $old = $user->cover_photo;
        $path = app(\App\Services\ImageProcessor::class)->storePath($request->file('cover'), 'covers/'.date('Y/m'), 'cover');
        $user->update(['cover_photo' => $path]);
        if ($old) Storage::disk(media_disk())->delete($old);
        return response()->json(['cover_url' => $user->cover_url]);
    }

    public function updateTheme(Request $request)
    {
        $request->validate(['theme' => ['required', \Illuminate\Validation\Rule::in(array_keys(config('themes.themes')))]]);
        Auth::user()->update(['theme' => $request->theme]);
        return response()->json(['theme' => $request->theme]);
    }

    public function friends(string $identifier)
    {
        $profile = $this->findProfile($identifier);
        $this->guard($profile, Auth::user());
        $can = $profile->visibleTo(Auth::user());
        // « Qui voit mes amis ? » (privacy_friends) s'applique ici
        $friends = $can['profile'] && $can['friends'] ? $this->friendService->getFriends($profile) : collect();
        return view('profile.friends', ['profile' => $profile, 'friends' => $friends, 'hidden' => ! ($can['profile'] && $can['friends'])]);
    }

    /** Les abonnés d'un membre : son public, comme sur TikTok. */
    public function followers(string $identifier)
    {
        return $this->listeAbonnements($identifier, 'abonnes');
    }

    /** Les comptes auxquels le membre est abonné. */
    public function followingList(string $identifier)
    {
        return $this->listeAbonnements($identifier, 'abonnements');
    }

    private function listeAbonnements(string $identifier, string $sens)
    {
        $profile = $this->findProfile($identifier);
        $this->guard($profile, Auth::user());
        $moi = Auth::user();

        $gens = ($sens === 'abonnes' ? $profile->followers() : $profile->following())
            ->where('is_active', true)->orderByDesc('users.followers_count')->orderBy('users.id')->paginate(30);

        $suivis = app(\App\Services\FollowService::class)->suivisParmi($moi, $gens->pluck('id'));

        return view('profile.abonnements', [
            'profile' => $profile, 'sens' => $sens, 'gens' => $gens, 'suivis' => $suivis,
        ]);
    }

    public function photos(string $identifier)
    {
        $profile = $this->findProfile($identifier);
        $this->guard($profile, Auth::user());
        $photos  = $this->profileService->getPhotos($profile, Auth::user());
        return view('profile.photos', compact('profile', 'photos'));
    }

    /** Toutes les vidéos du membre : publiées directement, reels, et ses lives enregistrés. */
    public function videos(string $identifier)
    {
        $profile = $this->findProfile($identifier);
        $this->guard($profile, Auth::user());
        $videos  = $this->profileService->getPostsWithMedia($profile, Auth::user(), 'videos');
        $replays = $videos->currentPage() === 1 ? $this->profileService->getReplays($profile, Auth::user()) : collect();
        return view('profile.videos', compact('profile', 'videos', 'replays'));
    }

    /** Tous les audios publiés par le membre. */
    public function audios(string $identifier)
    {
        $profile = $this->findProfile($identifier);
        $this->guard($profile, Auth::user());
        $audios  = $this->profileService->getPostsWithMedia($profile, Auth::user(), 'audios');
        return view('profile.audios', compact('profile', 'audios'));
    }

    public function about(string $identifier)
    {
        $profile    = $this->findProfile($identifier);
        $this->guard($profile, Auth::user());
        abort_unless($profile->visibleTo(Auth::user())['profile'], 403, 'Ce profil est privé.');
        $workEdu    = $profile->workEducation()->orderByDesc('is_current')->get();
        return view('profile.about', compact('profile', 'workEdu'));
    }

    /** Profil introuvable pour un compte bloqué (dans les deux sens), désactivé ou banni. */
    private function guard(User $profile, User $viewer): void
    {
        abort_if($profile->id !== $viewer->id && ($profile->isBlockedWith($viewer) || ! $profile->is_active || $profile->is_banned), 404);
    }

    public function activityLog()
    {
        $user  = Auth::user();
        $logs  = \App\Models\ActivityLog::where('user_id', $user->id)->latest()->paginate(30);
        return view('profile.activity', compact('logs'));
    }

    /**
     * Profil par nom d'utilisateur, ou par identifiant numérique.
     * PostgreSQL refuse de comparer une colonne entière à du texte : l'identifiant
     * n'est donc testé que si la valeur est réellement numérique.
     */
    private function findProfile(string $identifier): User
    {
        return User::where(function ($q) use ($identifier) {
            $q->where('username', $identifier);
            if (ctype_digit($identifier) && strlen($identifier) <= 18) {
                $q->orWhere('id', (int) $identifier);
            }
        })->firstOrFail();
    }
}
