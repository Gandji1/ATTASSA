<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Ads\AudienceTargeting;
use App\Services\ModerationService;
use App\Support\Audit;
use App\Support\Pays;
use Illuminate\Http\Request;

class UserManagerController extends Controller
{
    /** Rôles attribuables depuis l'administration. « super-admin » ne s'attribue jamais ici (commande artisan seulement). */
    public const ROLES = ['user', 'moderator', 'admin'];

    /** Rôles qu'un acteur peut attribuer : un super-administrateur : tous ; un administrateur : membre et modérateur. */
    public static function assignableBy(User $actor): array
    {
        return $actor->hasRole('super-admin') ? self::ROLES : ($actor->hasRole('admin') ? ['user', 'moderator'] : []);
    }

    /** L'acteur peut-il changer le rôle de cette cible ? (jamais soi-même ni un super-administrateur ; un administrateur seulement par un super-administrateur) */
    public static function canChangeRole(User $actor, User $target): bool
    {
        if ($actor->id === $target->id || $target->hasRole('super-admin')) return false;
        if (! self::assignableBy($actor)) return false;
        return ! $target->hasRole('admin') || $actor->hasRole('super-admin');
    }

    /** La liste telle que filtrée à l'écran (recherche, pays, état, rôle) : sert à l'affichage et au téléchargement. */
    private function filtree(Request $request, bool $coordonnees) {
        $query = User::query()->withCount('warnings')->with('roles');
        if ($request->filled('q')) {
            $q = trim((string) $request->q);
            $chiffres = ltrim(preg_replace('/\D+/', '', $q), '0');
            $numero = $coordonnees && strlen($chiffres) >= 4 && preg_match('/^[0-9+\s().\-]+$/', $q);
            $query->where(function ($qb) use ($q, $chiffres, $numero) {
                $qb->whereLike('first_name', "%{$q}%")->orWhereLike('last_name', "%{$q}%")->orWhereLike('email', "%{$q}%")->orWhereLike('username', "%{$q}%");
                if ($numero) $qb->orWhereLike('phone', "%{$chiffres}%");
            });
        }
        if ($request->filled('country') && Pays::existe($request->country)) $query->where('country', $request->country);
        if ($request->filled('status')) {
            match($request->status) {
                'banned'   => $query->where('is_banned',true),
                'verified' => $query->where('is_verified',true),
                'new'      => $query->whereDate('created_at',today()),
                'staff'    => $query->role(ModerationService::STAFF),
                'warned'   => $query->whereHas('warnings'),
                default    => null,
            };
        }
        if ($request->filled('role') && in_array($request->role, self::ROLES, true)) $query->role($request->role);
        return $query;
    }

    public function index(Request $request) {
        // Coordonnées (numéro, e-mail en fiche) : administrateurs seulement, pas les modérateurs
        $coordonnees = $request->user()->hasRole(['super-admin', 'admin']);
        $query = $this->filtree($request, $coordonnees);
        $users = $query->latest()->paginate(30)->withQueryString();
        // Pays représentés, avec le nombre de membres de chacun
        $pays = User::query()->whereNotNull('country')->selectRaw('country, count(*) as total')->groupBy('country')->orderByDesc('total')->pluck('total', 'country');
        $totalMembres = User::count();
        return view('admin.users.index', compact('users', 'pays', 'totalMembres', 'coordonnees'));
    }

    /** La liste des membres en Excel ou en PDF, avec les filtres de l'écran. Administrateurs seulement. */
    public function export(Request $request, string $format) {
        @set_time_limit(300);
        $query = $this->filtree($request, true);
        $total = (clone $query)->count();
        $genres = ['male' => 'Homme', 'female' => 'Femme', 'other' => 'Autre', 'prefer_not_to_say' => 'Non précisé'];
        $roles = ['super-admin' => 'Super-administrateur', 'admin' => 'Administrateur', 'moderator' => 'Modérateur', 'user' => 'Membre'];
        $region = function (User $u) {
            $cles = AudienceTargeting::regionsDe($u->current_city);
            return $cles ? (string) config("targeting.regions.{$cles[0]}.0") : '';
        };
        $statut = fn (User $u) => $u->is_banned ? 'Suspendu' : (! $u->is_active ? 'Désactivé' : ($u->is_verified ? 'Vérifié' : 'Normal'));
        $membres = fn () => (clone $query)->latest('id')->lazy(500);
        $nom = 'membres-attasa-'.now()->format('Y-m-d');
        Audit::log('members_export', null, ['format' => $format, 'membres' => $total]);

        if ($format === 'xlsx') {
            $fichier = \App\Support\Xlsx::ecrire(
                ['N°', 'Prénom', 'Nom', 'Pseudo', 'Téléphone', 'E-mail', 'Pays', 'Région', 'Ville actuelle', 'Ville natale', 'Genre', 'Date de naissance', 'Inscrit le', 'Statut', 'Rôle'],
                [6, 18, 18, 18, 18, 28, 18, 18, 18, 18, 12, 16, 16, 12, 18],
                (function () use ($membres, $genres, $roles, $region, $statut) {
                    $i = 0;
                    foreach ($membres() as $u) yield [++$i, $u->first_name, $u->last_name, $u->username, $u->phone, $u->email, Pays::nom($u->country, 'fr'), $region($u),
                        $u->current_city, $u->hometown, $genres[$u->gender] ?? '', $u->birth_date?->format('d/m/Y'), $u->created_at?->format('d/m/Y H:i'), $statut($u),
                        $roles[$u->roles->first()?->name ?? 'user'] ?? $u->roles->first()?->name];
                })(), 'Membres');

            return response()->download($fichier, $nom.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend(true);
        }

        $fichier = \App\Support\PdfTableau::ecrire('Attasa — Liste des membres au '.now()->format('d/m/Y'),
            ['N°' => 34, 'Nom' => 160, 'Téléphone' => 100, 'E-mail' => 138, 'Pays' => 100, 'Région / Ville' => 130, 'Inscrit le' => 60, 'Statut' => 64],
            (function () use ($membres, $region, $statut) {
                $i = 0;
                foreach ($membres() as $u) yield [++$i, $u->full_name, $u->phone, $u->email, Pays::nom($u->country, 'fr'), $region($u) ?: $u->current_city, $u->created_at?->format('d/m/Y'), $statut($u)];
            })(), $total);

        return response()->download($fichier, $nom.'.pdf', ['Content-Type' => 'application/pdf'])->deleteFileAfterSend(true);
    }

    /** Fiche complète d'un membre (administrateurs seulement). Jamais le mot de passe ni les secrets de connexion. */
    public function show(User $user) {
        $user->load(['roles', 'workEducation', 'warnings.issuedBy', 'socialAccounts', 'wallet']);
        $user->loadCount(['posts', 'reels', 'lives', 'followers', 'following', 'marketplaceListings']);
        return view('admin.users.show', [
            'membre'  => $user,
            'amis'    => $user->friends()->count(),
            'regions' => array_map(fn ($k) => config("targeting.regions.$k.0"), AudienceTargeting::regionsDe($user->current_city)),
        ]);
    }

    /** @param days : nombre de jours de suspension ; absent ou 0 = définitif (administrateurs seulement) */
    public function ban(Request $request, User $user, ModerationService $moderation) {
        $data = $request->validate(['reason'=>'required|string|max:500', 'days'=>'nullable|integer|min:0|max:3650', 'until'=>'nullable|date|after:now']);
        $days = isset($data['until']) ? max(1, (int) ceil(now()->diffInDays(\Illuminate\Support\Carbon::parse($data['until']), false)))
            : (isset($data['days']) && (int) $data['days'] > 0 ? (int) $data['days'] : null);
        $moderation->ban($request->user(), $user, $data['reason'], $days);
        return response()->json(['banned'=>true, 'until'=>$user->fresh()->banned_until]);
    }

    public function unban(Request $request, User $user, ModerationService $moderation) {
        $moderation->assertCanActOn($request->user(), $user);
        $moderation->unban($request->user(), $user);
        return response()->json(['unbanned'=>true]);
    }

    public function verify(Request $request, User $user) {
        app(ModerationService::class)->assertCanActOn($request->user(), $user);
        $user->update(['is_verified'=>true]);
        Audit::log('verify_user', $user);
        return response()->json(['verified'=>true]);
    }

    public function warn(Request $request, User $user, ModerationService $moderation) {
        $data = $request->validate(['reason'=>'required|string|max:500']);
        $w = $moderation->warn($request->user(), $user, $data['reason']);
        return response()->json(['warned'=>true, 'warnings'=>$user->warnings()->count(), 'banned'=>$user->fresh()->is_banned]);
    }

    /** Change le rôle d'un compte : membre, modérateur ou administrateur. Journalisé ; garde-fous dans canChangeRole/assignableBy. */
    public function role(Request $request, User $user) {
        $actor = $request->user();
        $data = $request->validate(['role' => 'required|string|in:'.implode(',', self::ROLES)]);
        abort_unless(self::canChangeRole($actor, $user), 403, 'Vous ne pouvez pas modifier le rôle de ce compte.');
        abort_unless(in_array($data['role'], self::assignableBy($actor), true), 403, 'Seul un super-administrateur peut nommer un administrateur.');
        $from = $user->roles->pluck('name')->all();
        if ($from === [$data['role']]) return response()->json(['role' => $data['role'], 'changed' => false]);
        $user->syncRoles([$data['role']]);
        Audit::log('role_change', $user, ['from' => $from, 'to' => $data['role']]);
        return response()->json(['role' => $data['role'], 'changed' => true]);
    }

    public function destroy(Request $request, User $user, ModerationService $moderation) {
        $moderation->destroyUser($request->user(), $user);
        return response()->json(['deleted'=>true]);
    }

    public function impersonate(User $user) {
        // SÉCURITÉ : réservé au super-admin, jamais sur un compte d'administration, journalisé
        abort_unless(auth()->user()->hasRole('super-admin'), 403);
        abort_if($user->hasRole(['super-admin','admin','moderator']), 403, 'Impossible de se connecter en tant qu\'administrateur.');
        Audit::log('impersonate', $user);
        session(['admin_id'=>auth()->id()]);
        auth()->login($user);
        return redirect('/');
    }

    public function stopImpersonate() {
        $adminId = session()->pull('admin_id');
        abort_unless($adminId, 403);
        auth()->loginUsingId($adminId);
        return redirect('/admin/users');
    }
}
