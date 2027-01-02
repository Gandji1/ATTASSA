<?php

/*
|--------------------------------------------------------------------------
| Attasa Book — routes web
|--------------------------------------------------------------------------
| Le fichier a été reconstruit à partir des contrôleurs, des vues et du JavaScript ; il est désormais
| contrôlé par les tests : chaque route pointe vers une méthode existante (SmokeTest), aucune route privée
| n'est accessible à un visiteur (RoutesProtegeesTest) et chaque module a ses tests fonctionnels.
*/

use App\Http\Controllers\{
    AdController, AppealController, ArcadeController, BirthdayController, CallController, CommentController,
    ConversationController, CreatorController, DataExportController, EventController,
    FeedController, FriendController, FriendListController, GamesController, GroupController, HashtagController,
    JobController, LiveBadgeController, LiveController, LiveModerationController, MarketplaceController, MarketplaceOrderController, MessageController,
    NotificationController, PageController, PageReviewController, PageSubscriptionController,
    PaymentMethodController, PollController, PostController, PostStatsController, PostViewController, ProfileController, ReelController, SoundController,
    StoryHighlightController, ReportController, SearchController, SearchHistoryController, SettingsController, StarController,
    StoryController, TipController, WalletController, WatchController, WorkEducationController
};
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Admin;
use Illuminate\Support\Facades\Route;

// ─── Pages légales (publiques) ────────────────────────────────────────────
Route::view('/terms', 'legal.terms')->name('terms');
Route::view('/privacy', 'legal.privacy')->name('privacy');
// Désinscription en un clic d'un type d'e-mail de notification : lien signé, sans connexion
Route::get('/notifications/email/{user}/{key}', [NotificationController::class, 'unsubscribeEmail'])->whereNumber('user')->where('key', '[a-z_]+')->middleware(['signed', 'throttle:20,1'])->name('notifications.unsubscribe');
Route::get('/cookies', [\App\Http\Controllers\CookieConsentController::class, 'policy'])->name('cookies');

// ─── Aperçus publics pour les réseaux sociaux (Facebook, WhatsApp…) ───────
// Ces pages sont ouvertes sans compte : les robots des réseaux ne sont jamais
// connectés et ne verraient sinon que l'écran de connexion. Elles ne montrent
// que du contenu déjà public (annonce en ligne, publication « tout le monde »).
Route::middleware('throttle:60,1')->group(function () {
    Route::get('/s/annonce/{listing}', [\App\Http\Controllers\ShareController::class, 'listing'])->name('share.listing');
    Route::get('/s/publication/{post}', [\App\Http\Controllers\ShareController::class, 'post'])->name('share.post');
    Route::get('/s/annonce/{listing}/image.jpg', [\App\Http\Controllers\ShareController::class, 'listingImage'])->name('share.listing.image');
    Route::get('/s/publication/{post}/image.jpg', [\App\Http\Controllers\ShareController::class, 'postImage'])->name('share.post.image');
});
Route::post('/cookies/consent', [\App\Http\Controllers\CookieConsentController::class, 'store'])->middleware('throttle:30,1')->name('cookies.consent');
// ─── Installation : PWA (manifeste, hors ligne), page /installer, téléchargements, liaison Android ───
Route::get('/installer', [\App\Http\Controllers\InstallerController::class, 'page'])->name('installer');
Route::get('/installer/telecharger/{platform}', [\App\Http\Controllers\InstallerController::class, 'download'])->middleware('throttle:60,1')->name('installer.download');
Route::get('/manifest.webmanifest', [\App\Http\Controllers\InstallerController::class, 'manifest'])->name('pwa.manifest');

/* Dictionnaire de traduction pour le JavaScript (Alpine, messages, boutons). */
Route::get('/i18n/{locale}.js', function (string $locale) {
    $chemin = lang_path($locale.'.json');
    $dico = is_file($chemin) ? (json_decode(file_get_contents($chemin), true) ?: []) : [];

    return response('window.__LANG='.json_encode($dico, JSON_UNESCAPED_UNICODE).';', 200, [
        'Content-Type'  => 'application/javascript; charset=utf-8',
        'Cache-Control' => 'public, max-age=86400',
    ]);
})->whereIn('locale', ['fr', 'en'])->name('i18n.js');

/* Image à la taille affichée (fabriquée une fois, puis servie comme un fichier normal) : voir media_apercu(). */
Route::get('/apercu/{taille}/{chemin}', \App\Http\Controllers\MediaApercuController::class)
    ->where('chemin', '.*')->whereIn('taille', ['avatar', 'vignette', 'moyen'])->name('media.apercu');
// Bouton « Refuser » de la notification d'appel (pas de session : la signature fait foi)
Route::post('/calls/{call}/refuser-lien', [CallController::class, 'refuseFromNotification'])->whereNumber('call')
    ->middleware(['signed:relative', 'throttle:30,1'])->name('calls.refuser-lien');
Route::get('/.well-known/assetlinks.json', [\App\Http\Controllers\InstallerController::class, 'assetLinks'])->name('pwa.assetlinks');
Route::get('/offline', [\App\Http\Controllers\InstallerController::class, 'offline'])->name('pwa.offline');
Route::view('/community-standards', 'legal.community-standards')->name('community-standards');

// ─── Notification du prestataire de paiement (sans session, sans CSRF) ───
// L'application Android échange le code de partage d'écran contre son jeton (sans session : le code fait foi, une fois)
Route::post('/ecran-android/echange', [\App\Http\Controllers\LiveEcranController::class, 'echange'])->middleware('throttle:20,1,ecran-echange')->name('lives.ecran.echange');

Route::post('/webhooks/livekit', \App\Http\Controllers\LiveKitWebhookController::class)
    ->middleware('throttle:webhooks')->name('webhooks.livekit');
Route::match(['get', 'post'], '/webhooks/cinetpay-transfer', [\App\Http\Controllers\PaymentWebhookController::class, 'cinetpayTransfer'])
    ->middleware('throttle:webhooks')->name('webhooks.cinetpay.transfer');
Route::match(['get', 'post'], '/webhooks/cinetpay', [\App\Http\Controllers\PaymentWebhookController::class, 'cinetpay'])
    ->middleware('throttle:webhooks')->name('webhooks.cinetpay');
// FedaPay, KKiaPay, PayDunya : une adresse par prestataire (/webhooks/fedapay…), signature vérifiée dans le contrôleur
Route::match(['get', 'post'], '/webhooks/{provider}', [\App\Http\Controllers\PaymentWebhookController::class, 'provider'])
    ->whereIn('provider', ['fedapay', 'kkiapay', 'paydunya'])
    ->middleware('throttle:webhooks')->name('webhooks.provider');

// ─── Pixel publicitaire (public, sans session ni CSRF : appelé depuis le site de l'annonceur) ───
Route::middleware(['throttle:pixel'])->withoutMiddleware([
    \Illuminate\Session\Middleware\StartSession::class,
    \Illuminate\View\Middleware\ShareErrorsFromSession::class,
    \Illuminate\Cookie\Middleware\EncryptCookies::class,
    \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
    \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
    \App\Http\Middleware\EnforceSiteSettings::class,
    \App\Http\Middleware\EnsureUserNotBanned::class,
    \App\Http\Middleware\TrackLastSeen::class,
])->name('px.')->group(function () {
    Route::get('/px/{pixelId}.js', [\App\Http\Controllers\AdPixelController::class, 'script'])->where('pixelId', 'px[a-z0-9]{10,38}')->name('script');
    Route::match(['get', 'post'], '/px/{pixelId}/event', [\App\Http\Controllers\AdPixelController::class, 'event'])->where('pixelId', 'px[a-z0-9]{10,38}')->name('event');
});

// ─── Connexion sociale : accessible aussi connecté (rattachement depuis les paramètres) ───
Route::middleware('throttle:guest')->name('auth.')->group(function () {
    Route::get('/auth/{provider}', [AuthController::class, 'redirectToProvider'])->whereIn('provider', ['google', 'apple'])->name('social');
    Route::match(['get', 'post'], '/auth/{provider}/callback', [AuthController::class, 'handleProviderCallback'])->whereIn('provider', ['google', 'apple'])->name('social.callback');
});

// ─── Authentification (invités) ───────────────────────────────────────────
Route::middleware(['guest', 'throttle:guest'])->name('auth.')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login.post');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register')->name('register.post');
    Route::get('/two-factor', [AuthController::class, 'show2fa'])->name('2fa');
    Route::post('/two-factor', [AuthController::class, 'verify2fa'])->middleware('throttle:two-factor')->name('2fa.verify');
    Route::view('/forgot-password', 'auth.forgot-password')->name('forgot');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->middleware('throttle:password-reset')->name('forgot.send');
    Route::get('/reset-password/{token}', fn (string $token) => view('auth.reset-password', ['token' => $token]))->name('reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:password-reset')->name('reset.update');
});

// Recours d'un membre suspendu (il ne peut pas se connecter : le mot de passe est vérifié dans le formulaire)
Route::middleware(['guest', 'throttle:guest'])->group(function () {
    Route::get('/appeal', [AppealController::class, 'guestForm'])->name('appeals.guest');
    Route::post('/appeal', [AppealController::class, 'guestStore'])->middleware('throttle:5,10')->name('appeals.guest.store');
});

Route::get('/sitemap.xml', [\App\Http\Controllers\SitemapController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [\App\Http\Controllers\SitemapController::class, 'robots'])->name('robots');

// ─── Visiteurs sans compte : parcourir (lecture seule), connexion demandée à l'action ───
Route::middleware('throttle:global')->group(function () {
    Route::get('/', [FeedController::class, 'index'])->name('feed.index');
    Route::get('/decouvrir/plus', [\App\Http\Controllers\VisiteurController::class, 'more'])->name('visiteur.more');
    Route::get('/videos', [\App\Http\Controllers\VisiteurController::class, 'videos'])->name('visiteur.videos');
    Route::get('/recherche', [\App\Http\Controllers\VisiteurController::class, 'search'])->name('visiteur.search');
    Route::get('/annonces', [\App\Http\Controllers\VisiteurController::class, 'marketplace'])->name('visiteur.marketplace');
    // Lives, hashtags et pages : lecture seule pour un visiteur (les actions demandent la connexion)
    Route::get('/live', [LiveController::class, 'index'])->name('lives.index');
    Route::get('/live/{live}', [LiveController::class, 'show'])->whereNumber('live')->name('lives.show');
    Route::post('/posts/views', [PostViewController::class, 'batch'])->middleware('throttle:60,1')->name('posts.views');
    // Affichages réels d'une publication : les visiteurs sans compte comptent aussi dans les statistiques
    Route::post('/posts/impressions', [PostStatsController::class, 'impressions'])->middleware('throttle:60,1')->name('posts.impressions');
    Route::get('/posts/compteurs', [PostViewController::class, 'compteurs'])->middleware('throttle:240,1')->name('posts.counts');
    Route::post('/posts/{post}/view', [PostViewController::class, 'store'])->whereNumber('post')->middleware('throttle:120,1')->name('posts.view');
    // Temps réellement regardé / écouté, envoyé par paquets pendant la lecture (visiteurs compris)
    Route::get('/posts/{post}/viewers', [\App\Http\Controllers\PostStatsController::class, 'viewers'])->whereNumber('post')->middleware('throttle:60,1')->name('posts.viewers');
    Route::post('/temps-de-lecture', [\App\Http\Controllers\WatchTimeController::class, 'store'])->middleware('throttle:120,1')->name('watch-time.store');
    Route::get('/live/{live}/rediffusion', [\App\Http\Controllers\LiveReplayController::class, 'show'])->whereNumber('live')->name('lives.replay');
    Route::post('/live/{live}/visiteur', [LiveController::class, 'visitorToken'])->whereNumber('live')->middleware('throttle:calls')->name('lives.visitor.token');
    Route::post('/live/{live}/ecoute', [LiveController::class, 'previewToken'])->whereNumber('live')->middleware('throttle:live-preview')->name('lives.preview');
    Route::get('/live/{live}/apercu', [LiveController::class, 'visitorPeek'])->whereNumber('live')->middleware('throttle:live-snapshot')->name('lives.visitor.peek');
    Route::get('/hashtag/{name}', [HashtagController::class, 'show'])->name('hashtags.show');
    Route::get('/boosts/{boost}/whatsapp', [AdController::class, 'whatsappClick'])->whereNumber('boost')->middleware('throttle:ads')->name('boosts.whatsapp');
    Route::get('/pages', [PageController::class, 'index'])->name('pages.index');
    Route::get('/pages/{page}', [PageController::class, 'show'])->where('page', '^(?!create$)[^/]+$')->name('pages.show');
    // Liens partagés : lisibles sans compte (un visiteur voit, la connexion est demandée à l'action). Les membres gardent leurs pages habituelles.
    Route::get('/posts/{post}', [PostController::class, 'show'])->whereNumber('post')->name('posts.show');
    // Environnement vidéo : plein écran, rien que des vidéos à dérouler
    Route::get('/videos/fil/{post?}', [WatchController::class, 'fil'])->whereNumber('post')->name('videos.fil');
    Route::get('/reels', [ReelController::class, 'index'])->name('reels.index');
    Route::get('/reels/{reel}', [ReelController::class, 'show'])->whereNumber('reel')->name('reels.show');
    Route::get('/watch', [WatchController::class, 'index'])->name('watch.index');
    Route::get('/marketplace', [MarketplaceController::class, 'index'])->name('marketplace.index');
    Route::get('/marketplace/{listing}', [MarketplaceController::class, 'show'])->where('listing', '^(?!(orders|create|selling|fresh|filter)$)[^/]+$')->name('marketplace.show');
    Route::get('/events', [EventController::class, 'index'])->name('events.index');
    Route::get('/events/{event}', [EventController::class, 'show'])->where('event', '^(?!create$)[^/]+$')->name('events.show');
    Route::get('/jobs', [JobController::class, 'index'])->name('jobs.index');
    Route::get('/jobs/{job}', [JobController::class, 'show'])->where('job', '^(?!(applications|recruiter|create)$)[^/]+$')->name('jobs.show');
    Route::get('/groups', [GroupController::class, 'index'])->name('groups.index');
    Route::get('/groups/{group}', [GroupController::class, 'show'])->where('group', '^(?!create$)[^/]+$')->name('groups.show');
});

Route::middleware(['auth', 'throttle:global'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('auth.logout');
    Route::view('/email/verify', 'auth.verify-email')->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])->middleware('signed')->name('verification.verify');
    Route::post('/email/verification-notification', [AuthController::class, 'resendVerification'])->middleware('throttle:6,1')->name('verification.send');

    // ─── Feed ─────────────────────────────────────────────────────────────
    Route::get('/feed/fresh', [FeedController::class, 'fresh'])->name('feed.fresh');
    Route::get('/feed/barre', [FeedController::class, 'barre'])->middleware('throttle:60,1')->name('feed.barre');
    Route::get('/feed/more', [FeedController::class, 'loadMore'])->name('feed.more');
    Route::get('/feed/chronological', [FeedController::class, 'chronological'])->name('feed.chronological');
    Route::get('/saved', [FeedController::class, 'saved'])->name('feed.saved');

    // ─── Publications ─────────────────────────────────────────────────────
    Route::post('/posts', [PostController::class, 'store'])->middleware(['throttle:posts', 'televersements'])->name('posts.store');
    // Gros fichiers : envoyés par morceaux (reprise après coupure) avant la publication
    Route::prefix('televersements')->middleware('throttle:1200,1,televersements')->group(function () {
        Route::post('/', [\App\Http\Controllers\TeleversementController::class, 'store'])->name('televersements.store');
        Route::get('/{id}', [\App\Http\Controllers\TeleversementController::class, 'show'])->name('televersements.show');
        Route::put('/{id}', [\App\Http\Controllers\TeleversementController::class, 'morceau'])->name('televersements.morceau');
        Route::post('/{id}/terminer', [\App\Http\Controllers\TeleversementController::class, 'terminer'])->name('televersements.terminer');
        Route::delete('/{id}', [\App\Http\Controllers\TeleversementController::class, 'destroy'])->name('televersements.destroy');
    });
    Route::get('/posts/saved', [PostController::class, 'saved'])->name('posts.saved');
    Route::get('/posts/{post}/stats', [PostStatsController::class, 'show'])->name('posts.stats');
    Route::put('/posts/{post}', [PostController::class, 'update'])->name('posts.update');
    Route::get('/posts/{post}/download/{media?}', [PostController::class, 'download'])->middleware('throttle:60,1')->whereNumber('media')->name('posts.download');
    Route::delete('/posts/{post}', [PostController::class, 'destroy'])->name('posts.destroy');
    Route::post('/posts/{post}/react', [PostController::class, 'react'])->name('posts.react');
    Route::post('/posts/{post}/share', [PostController::class, 'share'])->name('posts.share');
    Route::post('/posts/{post}/save', [PostController::class, 'save'])->name('posts.save');
    Route::delete('/posts/{post}/save', [PostController::class, 'unsave'])->name('posts.unsave');
    Route::post('/posts/{post}/hide', [PostController::class, 'hide'])->name('posts.hide');
    Route::post('/posts/{post}/pin', [PostController::class, 'pin'])->name('posts.pin');
    Route::post('/posts/{post}/unpin', [PostController::class, 'unpin'])->name('posts.unpin');
    Route::post('/posts/{post}/boost', [AdController::class, 'boostPost'])->middleware('throttle:wallet')->name('posts.boost');

    // ── Stickers et GIF ──
    Route::get('/stickers', [\App\Http\Controllers\StickerController::class, 'index'])->name('stickers.index');
    Route::post('/stickers', [\App\Http\Controllers\StickerController::class, 'store'])->middleware('throttle:20,1')->name('stickers.store');
    Route::post('/stickers/garder', [\App\Http\Controllers\StickerController::class, 'keep'])->name('stickers.keep');
    Route::delete('/stickers/{sticker}', [\App\Http\Controllers\StickerController::class, 'destroy'])->whereNumber('sticker')->name('stickers.destroy');
    Route::post('/stickers/packs/{pack}/acheter', [\App\Http\Controllers\StickerController::class, 'buy'])->middleware('throttle:wallet')->whereNumber('pack')->name('stickers.buy');
    Route::post('/marketplace/{listing}/boost', [AdController::class, 'boostListing'])->middleware('throttle:wallet')->whereNumber('listing')->name('marketplace.boost');

    // ─── Commentaires ─────────────────────────────────────────────────────
    Route::get('/posts/{post}/comments', [CommentController::class, 'index'])->name('comments.index');
    Route::post('/posts/{post}/comments', [CommentController::class, 'store'])->middleware('throttle:comments')->name('comments.store');
    Route::put('/comments/{comment}', [CommentController::class, 'update'])->name('comments.update');
    Route::delete('/comments/{comment}', [CommentController::class, 'destroy'])->name('comments.destroy');
    Route::post('/comments/{comment}/react', [CommentController::class, 'react'])->name('comments.react');
    Route::post('/comments/{comment}/pin', [CommentController::class, 'pin'])->name('comments.pin');
    Route::post('/comments/{comment}/unpin', [CommentController::class, 'unpin'])->name('comments.unpin');
    Route::get('/comments/{comment}/replies', [CommentController::class, 'loadReplies'])->name('comments.replies');

    // ─── Sondages ─────────────────────────────────────────────────────────
    Route::post('/polls/{poll}/vote', [PollController::class, 'vote'])->name('polls.vote');
    Route::get('/polls/{poll}/results', [PollController::class, 'results'])->name('polls.results');

    // ─── Profil ───────────────────────────────────────────────────────────
    Route::get('/profile', fn () => redirect()->route('profile.show', auth()->user()->username));
    Route::get('/profile/edit', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/interests', [ProfileController::class, 'updateInterests'])->name('profile.interests');
    // Contenu réservé aux adultes : activation (confirmation de majorité) et désactivation
    Route::post('/parametres/economie-donnees', [ProfileController::class, 'economieDonnees'])->name('economie-donnees');
    Route::post('/parametres/contenu-adulte', [ProfileController::class, 'activerContenuAdulte'])->name('contenu-adulte.activer');
    Route::delete('/parametres/contenu-adulte', [ProfileController::class, 'desactiverContenuAdulte'])->name('contenu-adulte.desactiver');
    Route::post('/profile/avatar', [ProfileController::class, 'updateAvatar'])->middleware('throttle:uploads')->name('profile.avatar');
    Route::post('/profile/cover', [ProfileController::class, 'updateCover'])->middleware('throttle:uploads')->name('profile.cover');
    Route::get('/profile/activity', [ProfileController::class, 'activityLog'])->name('profile.activity');
    // Jeton CSRF frais : une page ouverte hors ligne garde l'ancien ; la file d'attente le renouvelle avant d'envoyer
    Route::get('/session/jeton', fn () => response()->json(['token' => csrf_token(), 'user' => auth()->id()])->header('Cache-Control', 'no-store'))->name('session.token');
    Route::post('/profile/work-education', [WorkEducationController::class, 'store'])->name('work-education.store');
    Route::put('/profile/work-education/{entry}', [WorkEducationController::class, 'update'])->name('work-education.update');
    Route::delete('/profile/work-education/{entry}', [WorkEducationController::class, 'destroy'])->name('work-education.destroy');

    // ─── Amis & abonnements ───────────────────────────────────────────────
    Route::get('/friends', [FriendController::class, 'index'])->name('friends.index');
    Route::get('/friends/suggestions', [FriendController::class, 'suggestions'])->name('friends.suggestions');
    Route::post('/friends/{user}/send', [FriendController::class, 'send'])->middleware('throttle:social')->name('friends.send');
    Route::delete('/friends/{user}', [FriendController::class, 'unfriend'])->name('friends.unfriend');
    Route::post('/friendships/{friendship}/accept', [FriendController::class, 'accept'])->name('friendships.accept');
    Route::post('/friendships/{friendship}/decline', [FriendController::class, 'decline'])->name('friendships.decline');
    Route::delete('/friendships/{friendship}', [FriendController::class, 'cancel'])->name('friendships.cancel');
    Route::post('/users/{user}/follow', [FriendController::class, 'follow'])->middleware('throttle:social')->name('users.follow');
    Route::post('/users/{user}/unfollow', [FriendController::class, 'unfollow'])->name('users.unfollow');
    Route::post('/users/{user}/block', [FriendController::class, 'block'])->name('users.block');
    Route::post('/users/{user}/unblock', [FriendController::class, 'unblock'])->name('users.unblock');
    Route::post('/users/{user}/restrict', [FriendController::class, 'restrict'])->name('users.restrict');
    Route::post('/users/{user}/mute', [FriendController::class, 'mute'])->name('users.mute');
    Route::post('/users/{user}/unmute', [FriendController::class, 'unmute'])->name('users.unmute');
    Route::get('/friends/lists', [FriendListController::class, 'index'])->name('friends.lists');
    Route::get('/friends/lists/mine', [FriendListController::class, 'mine'])->name('friends.lists.mine');
    Route::post('/friends/lists', [FriendListController::class, 'store'])->name('friends.lists.store');
    Route::put('/friends/lists/{list}', [FriendListController::class, 'update'])->name('friends.lists.update');
    Route::delete('/friends/lists/{list}', [FriendListController::class, 'destroy'])->name('friends.lists.destroy');
    Route::post('/friends/lists/{list}/members', [FriendListController::class, 'addMember'])->name('friends.lists.members.add');
    Route::delete('/friends/lists/{list}/members/{user}', [FriendListController::class, 'removeMember'])->name('friends.lists.members.remove');
    Route::post('/users/{user}/unrestrict', [FriendController::class, 'unrestrict'])->name('users.unrestrict');

    // ─── Messagerie ───────────────────────────────────────────────────────
    Route::get('/messages', [ConversationController::class, 'index'])->name('messages.index');
    Route::post('/messages/{conversation}/read', [MessageController::class, 'markRead'])->name('messages.read');
    Route::post('/messages', [MessageController::class, 'store'])->middleware('throttle:messages')->name('messages.store');
    Route::get('/messages/search', [ConversationController::class, 'search'])->middleware('throttle:search')->name('messages.search');
    Route::get('/messages/unread-count', [ConversationController::class, 'unreadCount'])->name('messages.unread');
    Route::get('/messages/liste', [ConversationController::class, 'liste'])->name('messages.liste');
    Route::get('/messages/importants', [ConversationController::class, 'starred'])->name('messages.starred');
    Route::get('/messages/appels', [ConversationController::class, 'calls'])->name('messages.calls');
    Route::get('/messages/join/{token}', [ConversationController::class, 'joinShow'])->name('conversations.join.show');
    Route::post('/messages/join/{token}', [ConversationController::class, 'joinByLink'])->middleware('throttle:social')->name('conversations.join');
    Route::get('/messages/{conversation}', [ConversationController::class, 'show'])->name('messages.show');
    Route::get('/messages/{conversation}/messages', [MessageController::class, 'index'])->name('messages.list');
    Route::delete('/message/{message}', [MessageController::class, 'destroy'])->name('messages.destroy');
    Route::post('/message/{message}/react', [MessageController::class, 'react'])->name('messages.react');
    Route::post('/message/{message}/pin', [MessageController::class, 'pin'])->name('messages.pin');
    Route::delete('/message/{message}/pin', [MessageController::class, 'unpin'])->name('messages.unpin');
    Route::post('/message/{message}/forward', [MessageController::class, 'forward'])->name('messages.forward');
    Route::put('/message/{message}', [MessageController::class, 'update'])->middleware('throttle:messages')->name('messages.update');
    Route::get('/message/{message}/info', [MessageController::class, 'info'])->name('messages.info');
    Route::post('/message/{message}/star', [MessageController::class, 'star'])->name('messages.star');
    Route::post('/message/{message}/vote', [MessageController::class, 'vote'])->name('messages.vote');
    Route::post('/message/{message}/played', [MessageController::class, 'played'])->name('messages.played');
    Route::post('/message/{message}/vue-unique', [MessageController::class, 'viewOnce'])->name('messages.once');
    Route::post('/conversations/private', [ConversationController::class, 'createPrivate'])->name('conversations.private');
    Route::post('/conversations/group', [ConversationController::class, 'createGroup'])->name('conversations.group');
    Route::get('/conversations/contacts', [ConversationController::class, 'contacts'])->middleware('throttle:search')->name('conversations.contacts');
    Route::get('/conversations/{conversation}/info', [ConversationController::class, 'info'])->name('conversations.info');
    Route::post('/conversations/{conversation}/update', [ConversationController::class, 'update'])->name('conversations.update');
    Route::post('/conversations/{conversation}/members', [ConversationController::class, 'addMembers'])->middleware('throttle:social')->name('conversations.members.add');
    Route::delete('/conversations/{conversation}/members/{user}', [ConversationController::class, 'removeMember'])->name('conversations.members.remove');
    Route::post('/conversations/{conversation}/members/{user}/role', [ConversationController::class, 'setRole'])->name('conversations.members.role');
    Route::post('/conversations/{conversation}/link/reset', [ConversationController::class, 'resetLink'])->name('conversations.link.reset');
    Route::post('/conversations/{conversation}/archive', [ConversationController::class, 'archive'])->name('conversations.archive');
    Route::post('/conversations/{conversation}/mute', [ConversationController::class, 'mute'])->name('conversations.mute');
    Route::post('/conversations/{conversation}/pin', [ConversationController::class, 'pinChat'])->name('conversations.pin');
    Route::post('/conversations/{conversation}/favorite', [ConversationController::class, 'favorite'])->name('conversations.favorite');
    Route::post('/conversations/{conversation}/unread', [ConversationController::class, 'markUnread'])->name('conversations.unread');
    Route::post('/conversations/{conversation}/clear', [ConversationController::class, 'clear'])->name('conversations.clear');
    Route::post('/conversations/{conversation}/settings', [ConversationController::class, 'settings'])->name('conversations.settings');
    Route::get('/conversations/{conversation}/presence', [ConversationController::class, 'presence'])->name('conversations.presence');
    Route::get('/conversations/{conversation}/search', [ConversationController::class, 'searchIn'])->middleware('throttle:search')->name('conversations.search');
    Route::get('/conversations/{conversation}/media', [ConversationController::class, 'media'])->name('conversations.media');
    Route::get('/conversations/{conversation}/export', [ConversationController::class, 'export'])->middleware('throttle:search')->name('conversations.export');
    Route::post('/conversations/{conversation}/leave', [ConversationController::class, 'leave'])->name('conversations.leave');

    // ─── Appels WebRTC ────────────────────────────────────────────────────
    Route::post('/calls', [CallController::class, 'initiate'])->name('calls.initiate');
    Route::get('/calls/{call}', [CallController::class, 'show'])->whereNumber('call')->name('calls.show');
    Route::post('/calls/{call}/token', [CallController::class, 'token'])->middleware('throttle:calls')->name('calls.token');
    // Sonnerie : filet de sécurité quand le temps réel n'est pas joignable
    Route::get('/calls/pending', [CallController::class, 'pending'])->name('calls.pending');
    Route::post('/calls/{call}/decline', [CallController::class, 'decline'])->name('calls.decline');
    Route::post('/calls/{call}/join', [CallController::class, 'join'])->name('calls.join');
    Route::post('/calls/{call}/end', [CallController::class, 'end'])->name('calls.end');
    Route::get('/calls/{call}/status', [CallController::class, 'status'])->whereNumber('call')->name('calls.status');
    Route::post('/rooms', [CallController::class, 'createRoom'])->name('rooms.create');
    Route::get('/rooms/{token}', [CallController::class, 'joinRoom'])->name('rooms.join');

    // ─── Pages ────────────────────────────────────────────────────────────
    Route::get('/pages/create', [PageController::class, 'create'])->name('pages.create');
    Route::post('/pages', [PageController::class, 'store'])->name('pages.store');
    Route::put('/pages/{page}', [PageController::class, 'update'])->name('pages.update');
    Route::get('/pages/{page}/edit', [PageController::class, 'edit'])->name('pages.edit');
    Route::delete('/pages/{page}', [PageController::class, 'destroy'])->name('pages.destroy');
    Route::post('/pages/{page}/cover', [PageController::class, 'updateCover'])->middleware('throttle:uploads')->name('pages.cover');
    Route::post('/pages/{page}/notifications', [PageController::class, 'toggleNotifications'])->name('pages.notifications');
    Route::delete('/pages/{page}/admins/{user}', [PageController::class, 'removeAdmin'])->name('pages.admins.remove');
    Route::post('/pages/{page}/posts/{post}/pin', [PageController::class, 'pinPost'])->name('pages.posts.pin');
    Route::post('/pages/{page}/avatar', [PageController::class, 'updateAvatar'])->middleware('throttle:uploads')->name('pages.avatar');
    Route::delete('/pages/{page}/avatar', [PageController::class, 'removeAvatar'])->name('pages.avatar.remove');
    Route::delete('/pages/{page}/cover', [PageController::class, 'removeCover'])->name('pages.cover.remove');
    Route::post('/pages/{page}/follow', [PageController::class, 'follow'])->name('pages.follow');
    Route::post('/pages/{page}/unfollow', [PageController::class, 'unfollow'])->name('pages.unfollow');
    Route::post('/pages/{page}/admins', [PageController::class, 'addAdmin'])->name('pages.admins');
    Route::get('/pages/{page}/stats', [PageController::class, 'stats'])->name('pages.stats');
    Route::get('/pages/{page}/reviews', [PageReviewController::class, 'index'])->name('pages.reviews');
    Route::post('/pages/{page}/reviews', [PageReviewController::class, 'store'])->name('pages.reviews.store');
    Route::put('/pages/{page}/reviews', [PageReviewController::class, 'store'])->name('pages.reviews.update');
    Route::delete('/reviews/{review}', [PageReviewController::class, 'destroy'])->name('pages.reviews.destroy');
    Route::post('/pages/{page}/subscribe', [PageSubscriptionController::class, 'subscribe'])->name('pages.subscribe');
    Route::delete('/pages/{page}/subscribe', [PageSubscriptionController::class, 'cancel'])->name('pages.subscribe.cancel');
    Route::post('/pages/{page}/subscribe/resume', [PageSubscriptionController::class, 'resume'])->name('pages.subscribe.resume');

    // ─── Groupes ──────────────────────────────────────────────────────────
    Route::get('/groups/create', [GroupController::class, 'create'])->name('groups.create');
    Route::post('/groups', [GroupController::class, 'store'])->name('groups.store');
    Route::get('/groups/{group}/settings', [GroupController::class, 'settings'])->name('groups.settings');
    Route::put('/groups/{group}', [GroupController::class, 'update'])->name('groups.update');
    Route::post('/groups/{group}/avatar', [GroupController::class, 'updateAvatar'])->middleware('throttle:uploads')->name('groups.avatar');
    Route::post('/groups/{group}/cover', [GroupController::class, 'updateCover'])->middleware('throttle:uploads')->name('groups.cover');
    Route::delete('/groups/{group}/avatar', [GroupController::class, 'removeAvatar'])->name('groups.avatar.remove');
    Route::delete('/groups/{group}/cover', [GroupController::class, 'removeCover'])->name('groups.cover.remove');
    Route::delete('/groups/{group}', [GroupController::class, 'destroy'])->name('groups.destroy');
    Route::post('/groups/{group}/join', [GroupController::class, 'join'])->name('groups.join');
    Route::post('/groups/{group}/leave', [GroupController::class, 'leave'])->name('groups.leave');
    Route::post('/groups/{group}/members/{member}/approve', [GroupController::class, 'approveRequest'])->name('groups.approve');
    Route::post('/groups/{group}/members/{member}/reject', [GroupController::class, 'rejectRequest'])->name('groups.reject');
    Route::get('/groups/{group}/members', [GroupController::class, 'members'])->name('groups.members');
    Route::get('/groups/{group}/online', [GroupController::class, 'online'])->name('groups.online');
    Route::post('/groups/{group}/users/{user}/ban', [GroupController::class, 'ban'])->name('groups.ban');
    Route::delete('/groups/{group}/users/{user}/ban', [GroupController::class, 'unban'])->name('groups.unban');
    Route::post('/groups/{group}/sections', [GroupController::class, 'storeSection'])->middleware('throttle:social')->name('groups.sections.store');
    Route::put('/groups/{group}/sections/{section}', [GroupController::class, 'updateSection'])->name('groups.sections.update');
    Route::delete('/groups/{group}/sections/{section}', [GroupController::class, 'destroySection'])->name('groups.sections.destroy');
    Route::post('/groups/{group}/posts/{post}/section', [GroupController::class, 'moveToSection'])->name('groups.posts.section');
    Route::post('/groups/{group}/announcements/{post}', [GroupController::class, 'pinAnnouncement'])->name('groups.announce');
    Route::delete('/groups/{group}/announcements/{post}', [GroupController::class, 'unpinAnnouncement'])->name('groups.unannounce');

    // ─── Événements ───────────────────────────────────────────────────────
    Route::post('/events', [EventController::class, 'store'])->name('events.store');
    Route::get('/events/create', [EventController::class, 'create'])->name('events.create');
    Route::get('/events/{event}/edit', [EventController::class, 'edit'])->name('events.edit');
    Route::put('/events/{event}', [EventController::class, 'update'])->middleware('throttle:uploads')->name('events.update');
    Route::post('/events/{event}/cancel', [EventController::class, 'cancel'])->name('events.cancel');
    Route::post('/events/{event}/restore', [EventController::class, 'restore'])->name('events.restore');
    Route::post('/events/{event}/rsvp', [EventController::class, 'rsvp'])->name('events.rsvp');
    Route::post('/events/{event}/ticket', [EventController::class, 'buyTicket'])->name('events.ticket');
    Route::get('/events/{event}/invitable', [EventController::class, 'invitable'])->name('events.invitable');
    Route::post('/events/{event}/invite', [EventController::class, 'invite'])->name('events.invite');
    Route::get('/events/{event}/guests', [EventController::class, 'guests'])->name('events.guests');
    Route::post('/events/{event}/co-organizers', [EventController::class, 'addCoOrganizer'])->name('events.co.add');
    Route::delete('/events/{event}/co-organizers/{user}', [EventController::class, 'removeCoOrganizer'])->name('events.co.remove');
    Route::get('/events/{event}/calendar.ics', [EventController::class, 'ics'])->name('events.ics');
    Route::delete('/events/{event}', [EventController::class, 'destroy'])->name('events.destroy');

    // ─── Lives ────────────────────────────────────────────────────────────
    Route::get('/live/create', [LiveController::class, 'create'])->name('lives.create');
    Route::post('/live', [LiveController::class, 'store'])->name('lives.store');
    Route::get('/live/badges', [LiveBadgeController::class, 'catalog'])->name('lives.badges');
    Route::get('/live/stats', [LiveController::class, 'stats'])->name('lives.stats');
    Route::get('/live/next', [LiveController::class, 'next'])->name('lives.next');
    Route::post('/live/{live}/start', [LiveController::class, 'start'])->name('lives.start');
    Route::post('/live/{live}/token', [LiveController::class, 'token'])->middleware('throttle:calls')->name('lives.token');
    Route::post('/live/{live}/leave', [LiveController::class, 'leave'])->name('lives.leave');
    Route::post('/live/{live}/incident', [LiveController::class, 'incident'])->middleware('throttle:10,1')->name('lives.incident');
    Route::post('/live/{live}/guest/accept', [LiveController::class, 'acceptGuest'])->name('lives.guest.accept');
    Route::post('/live/{live}/guest/decline', [LiveController::class, 'declineGuest'])->name('lives.guest.decline');
    Route::get('/live/invitations', [LiveController::class, 'invitations'])->middleware('throttle:live-snapshot')->name('lives.invitations');
    Route::post('/live/{live}/guests/mute-all', [LiveController::class, 'muteAll'])->name('lives.guests.muteall');
    Route::post('/live/{live}/guests/{user}/mute', [LiveController::class, 'muteGuest'])->name('lives.guests.mute');
    Route::post('/live/{live}/guests/{user}/remove', [LiveController::class, 'removeGuest'])->name('lives.guests.remove');
    Route::post('/live/{live}/message', [LiveController::class, 'sendMessage'])->middleware('throttle:messages')->name('lives.message');
    Route::post('/live/{live}/react', [LiveController::class, 'react'])->middleware('throttle:live-react')->name('lives.react');
    Route::post('/live/{live}/favorite', [LiveController::class, 'favorite'])->middleware('throttle:live-snapshot')->name('lives.favorite');
    Route::get('/live/{live}/snapshot', [LiveController::class, 'snapshot'])->middleware('throttle:live-snapshot')->name('lives.snapshot');
    Route::post('/live/{live}/thumbnail', [LiveController::class, 'thumbnail'])->middleware('throttle:uploads')->name('lives.thumbnail');
    Route::patch('/live/{live}/settings', [LiveModerationController::class, 'settings'])->name('lives.settings');
    Route::put('/live/{live}/slots', [LiveModerationController::class, 'slots'])->name('lives.slots');
    // Boutique en direct : l'hôte met un de ses articles du Marketplace en avant pendant le live
    Route::get('/live/{live}/articles', [LiveModerationController::class, 'sellable'])->name('lives.sellable');
    Route::post('/live/{live}/article', [LiveModerationController::class, 'product'])->name('lives.product');
    Route::post('/live/{live}/lien', [\App\Http\Controllers\LiveLienController::class, 'store'])->whereNumber('live')->middleware('throttle:20,1,lien')->name('lives.lien.store');
    Route::patch('/live/{live}/lien', [\App\Http\Controllers\LiveLienController::class, 'update'])->whereNumber('live')->middleware('throttle:120,1,lien-etat')->name('lives.lien.update');
    Route::delete('/live/{live}/lien', [\App\Http\Controllers\LiveLienController::class, 'destroy'])->whereNumber('live')->name('lives.lien.destroy');
    // Écran d'un téléphone Android : code à usage unique pour l'application installée, et arrêt depuis la page du live
    Route::post('/live/{live}/ecran/code', [\App\Http\Controllers\LiveEcranController::class, 'code'])->whereNumber('live')->middleware('throttle:30,1,ecran')->name('lives.ecran.code');
    Route::delete('/live/{live}/ecran', [\App\Http\Controllers\LiveEcranController::class, 'destroy'])->whereNumber('live')->name('lives.ecran.destroy');
    Route::post('/live/{live}/pin/{message}', [LiveModerationController::class, 'pin'])->name('lives.pin');
    Route::delete('/live/{live}/pin', [LiveModerationController::class, 'unpin'])->name('lives.unpin');
    Route::delete('/live/{live}/messages/{message}', [LiveModerationController::class, 'deleteMessage'])->name('lives.messages.delete');
    Route::post('/live/{live}/restrict/{user}', [LiveModerationController::class, 'restrict'])->name('lives.restrict');
    Route::delete('/live/{live}/restrict/{user}', [LiveModerationController::class, 'lift'])->name('lives.lift');
    Route::post('/live/{live}/moderators/{user}', [LiveModerationController::class, 'toggleModerator'])->name('lives.moderators.toggle');
    Route::post('/live/{live}/battle', [LiveModerationController::class, 'battleStart'])->name('lives.battle.start');
    Route::post('/live/{live}/battle/end', [LiveModerationController::class, 'battleEnd'])->name('lives.battle.end');
    Route::post('/live/{live}/end', [LiveController::class, 'end'])->name('lives.end');
    Route::post('/live/{live}/enregistrement', [\App\Http\Controllers\LiveReplayController::class, 'chunk'])->whereNumber('live')->middleware('throttle:live-rec')->name('lives.rec.chunk');
    Route::get('/live/{live}/rediffusion/telecharger', [\App\Http\Controllers\LiveReplayController::class, 'download'])->whereNumber('live')->middleware('throttle:60,1')->name('lives.replay.download');
    Route::patch('/live/{live}/rediffusion', [\App\Http\Controllers\LiveReplayController::class, 'update'])->whereNumber('live')->name('lives.replay.update');
    Route::delete('/live/{live}/rediffusion', [\App\Http\Controllers\LiveReplayController::class, 'destroy'])->whereNumber('live')->name('lives.replay.destroy');
    Route::post('/live/{live}/invite', [LiveController::class, 'inviteGuest'])->name('lives.invite');
    Route::get('/live/{live}/invitables', [LiveController::class, 'invitable'])->middleware('throttle:live-snapshot')->name('lives.invitables');
    Route::post('/live/{live}/guest/request', [LiveController::class, 'requestJoin'])->middleware('throttle:20,1')->name('lives.guest.request');
    Route::post('/live/{live}/guests/{user}/answer', [LiveController::class, 'answerRequest'])->name('lives.guests.answer');
    Route::get('/live/{live}/audience', [LiveBadgeController::class, 'audience'])->name('lives.audience');
    Route::post('/live/{live}/badges', [LiveBadgeController::class, 'buy'])->middleware('throttle:live-gift')->name('lives.badges.buy');

    // ─── Stories ──────────────────────────────────────────────────────────
    Route::get('/stories', [StoryController::class, 'index'])->name('stories.index');
    Route::post('/stories', [StoryController::class, 'store'])->middleware(['throttle:uploads', 'televersements'])->name('stories.store');
    Route::get('/stories/create', [StoryController::class, 'create'])->name('stories.create');
    Route::post('/stories/{story}/reshare', [StoryController::class, 'reshare'])->middleware('throttle:30,1')->name('stories.reshare');
    Route::post('/stories/{story}/reply', [StoryController::class, 'reply'])->middleware('throttle:messages')->name('stories.reply');
    Route::post('/highlights', [StoryHighlightController::class, 'store'])->name('highlights.store');
    Route::get('/highlights/{highlight}', [StoryHighlightController::class, 'show'])->name('highlights.show');
    Route::post('/highlights/{highlight}/stories', [StoryHighlightController::class, 'addStories'])->name('highlights.add');
    Route::delete('/highlights/{highlight}/stories/{storyId}', [StoryHighlightController::class, 'removeStory'])->name('highlights.remove');
    Route::delete('/highlights/{highlight}', [StoryHighlightController::class, 'destroy'])->name('highlights.destroy');
    Route::get('/stories/archive', [StoryController::class, 'archive'])->name('stories.archive');
    Route::post('/stories/{story}/view', [StoryController::class, 'view'])->name('stories.view');
    Route::get('/stories/{story}/viewers', [StoryController::class, 'viewers'])->name('stories.viewers');
    Route::delete('/stories/{story}', [StoryController::class, 'destroy'])->name('stories.destroy');

    // ─── Reels ────────────────────────────────────────────────────────────
    Route::get('/reels/create', [ReelController::class, 'create'])->name('reels.create');
    Route::post('/reels', [ReelController::class, 'store'])->middleware(['throttle:uploads', 'televersements'])->name('reels.store');
    Route::get('/reels/drafts/{draft}', [ReelController::class, 'draft'])->name('reels.draft');
    Route::get('/reels/drafts/{draft}/status', [ReelController::class, 'draftStatus'])->name('reels.draft.status');
    Route::get('/comments/{comment}/reply-avatar', [ReelController::class, 'replyAvatar'])->whereNumber('comment')->name('reels.reply-avatar');
    Route::get('/sounds', [SoundController::class, 'index'])->name('sounds.index');
    Route::post('/sounds', [SoundController::class, 'store'])->middleware('throttle:20,1')->name('sounds.store');
    Route::get('/sounds/pick', [SoundController::class, 'pick'])->name('sounds.pick');
    Route::get('/sounds/{sound}', [SoundController::class, 'show'])->name('sounds.show');
    Route::get('/sounds/{sound}/status', [SoundController::class, 'status'])->name('sounds.status');
    Route::put('/sounds/{sound}', [SoundController::class, 'update'])->name('sounds.update');
    Route::delete('/sounds/{sound}', [SoundController::class, 'destroy'])->name('sounds.destroy');
    Route::post('/sounds/{sound}/favorite', [SoundController::class, 'favorite'])->name('sounds.favorite');
    Route::get('/reels/{reel}/creations', [ReelController::class, 'creations'])->whereNumber('reel')->name('reels.creations');
    Route::put('/reels/{reel}', [ReelController::class, 'update'])->name('reels.update');
    Route::post('/reels/{reel}/view', [ReelController::class, 'view'])->name('reels.view');
    Route::delete('/reels/{reel}', [ReelController::class, 'destroy'])->name('reels.destroy');

    // ─── Watch ────────────────────────────────────────────────────────────
    Route::get('/watch/history', [WatchController::class, 'history'])->name('watch.history');
    Route::delete('/watch/history', [WatchController::class, 'clearHistory'])->name('watch.history.clear');
    Route::delete('/watch/history/{post}', [WatchController::class, 'removeFromHistory'])->name('watch.history.remove');
    Route::get('/watch/playlists/mine', [WatchController::class, 'mine'])->name('watch.playlists.mine');
    Route::post('/watch/playlists', [WatchController::class, 'createPlaylist'])->name('watch.playlists.store');
    Route::get('/watch/playlists/{playlist}', [WatchController::class, 'playlist'])->name('watch.playlist');
    Route::put('/watch/playlists/{playlist}', [WatchController::class, 'updatePlaylist'])->name('watch.playlist.update');
    Route::delete('/watch/playlists/{playlist}', [WatchController::class, 'destroyPlaylist'])->name('watch.playlist.destroy');
    Route::post('/watch/playlists/{playlist}/add', [WatchController::class, 'addToPlaylist'])->name('watch.playlist.add');
    Route::post('/watch/playlists/{playlist}/reorder', [WatchController::class, 'reorderPlaylist'])->name('watch.playlist.reorder');
    Route::delete('/watch/playlists/{playlist}/videos/{post}', [WatchController::class, 'removeFromPlaylist'])->name('watch.playlist.remove');
    Route::get('/watch/{post}', [WatchController::class, 'show'])->name('watch.show');
    Route::post('/watch/{post}/progress', [WatchController::class, 'progress'])->middleware('throttle:120,1')->name('watch.progress');
    Route::post('/watch/{post}/save', [WatchController::class, 'save'])->name('watch.save');
    Route::delete('/watch/{post}/save', [WatchController::class, 'unsave'])->name('watch.unsave');

    // ─── Notifications ────────────────────────────────────────────────────
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/count', [NotificationController::class, 'count'])->name('notifications.count');
    Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::delete('/notifications/{id}', [NotificationController::class, 'destroy'])->name('notifications.destroy');
    Route::post('/push/subscribe', [\App\Http\Controllers\PushSubscriptionController::class, 'store'])->middleware('throttle:20,1')->name('push.subscribe');
    Route::delete('/push/subscribe', [\App\Http\Controllers\PushSubscriptionController::class, 'destroy'])->middleware('throttle:20,1')->name('push.unsubscribe');

    // ─── Recherche & hashtags ─────────────────────────────────────────────
    Route::get('/search', [SearchController::class, 'index'])->middleware('throttle:search')->name('search.index');
    Route::get('/search/suggest', [SearchController::class, 'suggest'])->middleware('throttle:search')->name('search.suggest');
    Route::get('/search/history', [SearchHistoryController::class, 'index'])->name('search.history');
    Route::delete('/search/history', [SearchHistoryController::class, 'clear'])->name('search.history.clear');
    Route::delete('/search/history/{entry}', [SearchHistoryController::class, 'remove'])->name('search.history.remove');
    Route::post('/hashtag/{name}/follow', [HashtagController::class, 'follow'])->middleware('throttle:social')->name('hashtags.follow');
    Route::get('/hashtags/trending', [HashtagController::class, 'trending'])->name('hashtags.trending');
    Route::get('/hashtags/search', [HashtagController::class, 'search'])->name('hashtags.search');

    // ─── Marketplace ──────────────────────────────────────────────────────
    Route::get('/marketplace/orders', [MarketplaceOrderController::class, 'index'])->name('marketplace.orders');
    Route::get('/marketplace/create', [MarketplaceController::class, 'create'])->name('marketplace.create');
    Route::get('/marketplace/selling', [MarketplaceController::class, 'seller'])->name('marketplace.seller');
    Route::get('/marketplace/fresh', [MarketplaceController::class, 'fresh'])->name('marketplace.fresh');
    Route::get('/marketplace/filter', [MarketplaceController::class, 'filter'])->name('marketplace.filter');
    Route::post('/marketplace', [MarketplaceController::class, 'store'])->middleware('throttle:uploads')->name('marketplace.store');
    Route::get('/marketplace/{listing}/edit', [MarketplaceController::class, 'edit'])->name('marketplace.edit');
    Route::put('/marketplace/{listing}', [MarketplaceController::class, 'update'])->middleware('throttle:uploads')->name('marketplace.update');
    Route::post('/marketplace/{listing}/status', [MarketplaceController::class, 'setStatus'])->name('marketplace.status');
    Route::post('/marketplace/{listing}/contact', [MarketplaceController::class, 'contact'])->middleware('throttle:messages')->name('marketplace.contact');
    Route::post('/marketplace/{listing}/pay', [MarketplaceOrderController::class, 'pay'])->middleware('throttle:wallet')->name('marketplace.pay');
    Route::post('/marketplace-orders/{order}/deliver', [MarketplaceOrderController::class, 'deliver'])->name('marketplace.orders.deliver');
    Route::post('/marketplace-orders/{order}/confirm', [MarketplaceOrderController::class, 'confirm'])->name('marketplace.orders.confirm');
    Route::post('/marketplace-orders/{order}/cancel', [MarketplaceOrderController::class, 'cancel'])->name('marketplace.orders.cancel');
    Route::post('/marketplace-orders/{order}/dispute', [MarketplaceOrderController::class, 'dispute'])->name('marketplace.orders.dispute');
    Route::post('/marketplace-orders/{order}/reply', [MarketplaceOrderController::class, 'reply'])->name('marketplace.orders.reply');
    Route::post('/marketplace-offers/{offer}', [MarketplaceController::class, 'respondOffer'])->name('marketplace.offers.respond');
    Route::delete('/marketplace/{listing}', [MarketplaceController::class, 'destroy'])->name('marketplace.destroy');
    Route::post('/marketplace/{listing}/save', [MarketplaceController::class, 'save'])->name('marketplace.save');
    Route::delete('/marketplace/{listing}/save', [MarketplaceController::class, 'unsave'])->name('marketplace.unsave');
    Route::post('/marketplace/{listing}/offer', [MarketplaceController::class, 'makeOffer'])->name('marketplace.offer');

    // ─── Emplois ──────────────────────────────────────────────────────────
    Route::get('/jobs/applications', [JobController::class, 'applications'])->name('jobs.applications');
    Route::get('/jobs/recruiter', [JobController::class, 'recruiter'])->name('jobs.recruiter');
    Route::get('/jobs/create', [JobController::class, 'create'])->name('jobs.create');
    Route::post('/jobs', [JobController::class, 'store'])->name('jobs.store');
    Route::get('/jobs/{job}/edit', [JobController::class, 'edit'])->name('jobs.edit');
    Route::put('/jobs/{job}', [JobController::class, 'update'])->name('jobs.update');
    Route::delete('/jobs/{job}', [JobController::class, 'destroy'])->name('jobs.destroy');
    Route::post('/jobs/{job}/reopen', [JobController::class, 'reopen'])->name('jobs.reopen');
    Route::delete('/job-applications/{application}', [JobController::class, 'withdraw'])->name('jobs.applications.withdraw');
    Route::post('/jobs/{job}/apply', [JobController::class, 'apply'])->name('jobs.apply');
    Route::post('/jobs/{job}/close', [JobController::class, 'close'])->name('jobs.close');
    Route::put('/job-applications/{application}', [JobController::class, 'updateApplication'])->name('jobs.applications.update');
    Route::get('/job-applications/{application}/cv', [JobController::class, 'cv'])->name('jobs.applications.cv');

    // ─── Publicités ───────────────────────────────────────────────────────
    Route::get('/ads', [AdController::class, 'dashboard'])->name('ads.dashboard');
    Route::get('/ads/pixels', [\App\Http\Controllers\AdPixelController::class, 'index'])->name('ads.pixels');
    Route::post('/ads/pixels', [\App\Http\Controllers\AdPixelController::class, 'store'])->middleware('throttle:social')->name('ads.pixels.store');
    Route::post('/ads/pixels/{pixel}/rotate', [\App\Http\Controllers\AdPixelController::class, 'rotateToken'])->name('ads.pixels.rotate');
    Route::delete('/ads/pixels/{pixel}', [\App\Http\Controllers\AdPixelController::class, 'destroy'])->name('ads.pixels.destroy');
    Route::get('/ads/billing', [AdController::class, 'billing'])->name('ads.billing');
    Route::post('/ads/campaigns', [AdController::class, 'storeCampaign'])->middleware('throttle:wallet')->name('ads.campaigns.store');
    Route::post('/ads/campaigns/{campaign}/action', [AdController::class, 'campaignAction'])->name('ads.campaigns.action');
    Route::get('/ads/targeting-options', [AdController::class, 'targetingOptions'])->name('ads.targeting');
    Route::get('/posts/{post}/boost/en-cours', [AdController::class, 'boostEnCours'])->whereNumber('post')->name('posts.boost.encours');
    Route::get('/marketplace/{listing}/boost/en-cours', [AdController::class, 'boostListingEnCours'])->whereNumber('listing')->name('marketplace.boost.encours');
    Route::post('/ads/audience-estimate', [AdController::class, 'audienceEstimate'])->middleware('throttle:60,1')->name('ads.audience.estimate');
    Route::post('/ads/boosts/{boost}/whatsapp', [AdController::class, 'boostWhatsapp'])->whereNumber('boost')->name('ads.boosts.whatsapp');
    Route::post('/ads/boosts/{boost}/cancel', [AdController::class, 'boostAction'])->name('ads.boosts.cancel');
    Route::post('/ads/boosts/{boost}/{action}', [AdController::class, 'boostAction'])->whereIn('action', ['pause', 'resume'])->whereNumber('boost')->name('ads.boosts.action');
    Route::get('/ads/boosts', [AdController::class, 'boosts'])->name('ads.boosts');
    Route::get('/ads/boosts/{boost}/stats', [AdController::class, 'boostStats'])->whereNumber('boost')->name('ads.boosts.stats');
    Route::post('/ads/{kind}/{id}/impression', [AdController::class, 'impression'])->middleware('throttle:ads')->whereIn('kind', ['ad','boost'])->whereNumber('id')->name('ads.impression');
    Route::get('/ads/{kind}/{id}/click', [AdController::class, 'click'])->middleware('throttle:ads')->whereIn('kind', ['ad','boost'])->whereNumber('id')->name('ads.click');
    Route::get('/ads/campaigns/{campaign}/stats', [AdController::class, 'campaignStats'])->name('ads.campaigns.stats');
    Route::post('/ads/campaigns/{campaign}/adsets', [AdController::class, 'storeAdSet'])->name('ads.adsets.store');
    Route::post('/ads/adsets/{adSet}/ads', [AdController::class, 'storeAd'])->name('ads.ads.store');

    // ─── Monétisation & portefeuille ──────────────────────────────────────
    Route::get('/creator', [CreatorController::class, 'dashboard'])->name('creator.dashboard');
    Route::post('/creator/apply', [CreatorController::class, 'apply'])->name('creator.apply');
    Route::post('/creator/follower-payout', [CreatorController::class, 'followerPayout'])->middleware('throttle:wallet')->name('creator.follower-payout');
    Route::post('/creator/withdraw', [CreatorController::class, 'withdraw'])->middleware('throttle:wallet')->name('creator.withdraw');
    Route::post('/stars', [StarController::class, 'send'])->middleware('throttle:wallet')->name('stars.send');
    Route::post('/tips', [TipController::class, 'store'])->middleware('throttle:wallet')->name('tips.store');
    Route::get('/wallet', [WalletController::class, 'index'])->name('wallet.index');
    Route::get('/wallet/dotation', [WalletController::class, 'dotation'])->name('wallet.dotation');
    Route::match(['get', 'post'], '/wallet/topup/return', [WalletController::class, 'topupReturn'])->name('wallet.topup.return');
    Route::get('/wallet/topup/pay/{reference}', [WalletController::class, 'topupPay'])->name('wallet.topup.pay');
    Route::post('/wallet/withdraw', [WalletController::class, 'withdraw'])->middleware('throttle:wallet')->name('wallet.withdraw');
    Route::post('/wallet/topup', [WalletController::class, 'topup'])->middleware('throttle:wallet')->name('wallet.topup');
    Route::post('/wallet/send', [WalletController::class, 'send'])->middleware('throttle:wallet')->name('wallet.send');
    Route::post('/wallet/pin', [WalletController::class, 'setPin'])->middleware('throttle:wallet')->name('wallet.pin');
    Route::get('/verification', [\App\Http\Controllers\VerificationController::class, 'create'])->name('verification.create');
    Route::post('/verification', [\App\Http\Controllers\VerificationController::class, 'store'])->middleware('throttle:uploads')->name('verification.store');
    Route::get('/payment-methods', [PaymentMethodController::class, 'index'])->name('payment-methods.index');
    Route::post('/payment-methods', [PaymentMethodController::class, 'store'])->middleware('throttle:wallet')->name('payment-methods.store');
    Route::post('/payment-methods/{method}/default', [PaymentMethodController::class, 'setDefault'])->name('payment-methods.default');
    Route::delete('/payment-methods/{method}', [PaymentMethodController::class, 'destroy'])->name('payment-methods.destroy');

    // ─── Jeux & anniversaires ─────────────────────────────────────────────
    Route::get('/games', [GamesController::class, 'index'])->name('games.index');
    Route::post('/games/challenge', [GamesController::class, 'challenge'])->middleware('throttle:social')->name('games.challenge');
    Route::get('/games/challenges/{challenge}', [GamesController::class, 'show'])->name('games.challenges.show');
    Route::post('/games/challenges/{challenge}/accept', [GamesController::class, 'accept'])->name('games.challenges.accept');
    Route::post('/games/challenges/{challenge}/decline', [GamesController::class, 'decline'])->name('games.challenges.decline');
    // Jeux d'arcade (course, football) : seul ou à deux avec un ami
    Route::get('/games/race', [ArcadeController::class, 'show'])->defaults('game', 'race')->name('games.race');
    Route::get('/games/football', [ArcadeController::class, 'show'])->defaults('game', 'football')->name('games.football');
    Route::post('/games/rooms', [ArcadeController::class, 'invite'])->middleware('throttle:social')->name('games.rooms.invite');
    Route::get('/games/rooms/{room}', [ArcadeController::class, 'room'])->name('games.rooms.show');
    Route::get('/games/rooms/{room}/status', [ArcadeController::class, 'status'])->name('games.rooms.status');
    Route::post('/games/rooms/{room}/accept', [ArcadeController::class, 'accept'])->name('games.rooms.accept');
    Route::post('/games/rooms/{room}/decline', [ArcadeController::class, 'decline'])->name('games.rooms.decline');
    Route::post('/games/rooms/{room}/result', [ArcadeController::class, 'result'])->middleware('throttle:60,1')->name('games.rooms.result');
    Route::get('/games/{gameId}', [GamesController::class, 'play'])->name('games.play');
    Route::get('/birthdays', [BirthdayController::class, 'index'])->name('birthdays.index');
    Route::post('/birthdays/{user}/wish', [BirthdayController::class, 'wish'])->middleware('throttle:social')->name('birthdays.wish');

    // ─── Signalements & recours ───────────────────────────────────────────
    Route::post('/reports', [ReportController::class, 'store'])->middleware('throttle:reports')->name('reports.store');
    Route::get('/reports/mine', [ReportController::class, 'mySentReports'])->name('reports.mine');
    Route::get('/appeals', [AppealController::class, 'index'])->name('appeals.index');
    Route::post('/appeals', [AppealController::class, 'store'])->middleware('throttle:reports')->name('appeals.store');
    Route::post('/announcements/{announcement}/dismiss', [Admin\AnnouncementController::class, 'dismiss'])->name('announcements.dismiss');

    // ─── Paramètres ───────────────────────────────────────────────────────
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::put('/settings/password', [SettingsController::class, 'updatePassword'])->name('settings.password');
    Route::put('/settings/privacy', [SettingsController::class, 'updatePrivacy'])->name('settings.privacy');
    Route::match(['put', 'post'], '/settings/theme', [SettingsController::class, 'updateTheme'])->name('settings.theme');
    Route::get('/settings/theme-get', fn () => response()->json(['theme' => auth()->user()->theme ?? 'orange']))->name('settings.theme.get');
    Route::put('/settings/language', [SettingsController::class, 'updateLanguage'])->name('settings.language');
    Route::get('/settings/notifications', [SettingsController::class, 'notifications'])->name('settings.notifications.show');
    Route::put('/settings/notifications', [SettingsController::class, 'updateNotifications'])->name('settings.notifications');
    Route::put('/settings/email', [SettingsController::class, 'updateEmail'])->name('settings.email');
    Route::post('/settings/2fa/recovery-codes', [SettingsController::class, 'regenerateRecoveryCodes'])->name('settings.2fa.recovery');
    Route::delete('/settings/sessions', [SettingsController::class, 'revokeOtherSessions'])->name('settings.sessions.revoke-others');
    Route::post('/settings/2fa/enable', [SettingsController::class, 'enable2FA'])->name('settings.2fa.enable');
    Route::post('/settings/2fa/confirm', [SettingsController::class, 'confirm2FA'])->name('settings.2fa.confirm');
    Route::delete('/settings/2fa', [SettingsController::class, 'disable2FA'])->name('settings.2fa.disable');
    Route::get('/settings/sessions', [SettingsController::class, 'sessions'])->name('settings.sessions');
    Route::delete('/settings/sessions/{id}', [SettingsController::class, 'revokeSession'])->name('settings.sessions.revoke');
    Route::delete('/settings/trusted-devices', [SettingsController::class, 'revokeAllTrustedDevices'])->name('settings.trusted.revoke-all');
    Route::delete('/settings/trusted-devices/{id}', [SettingsController::class, 'revokeTrustedDevice'])->whereNumber('id')->name('settings.trusted.revoke');
    Route::delete('/settings/social/{provider}', [AuthController::class, 'unlinkProvider'])->whereIn('provider', ['google', 'apple'])->name('settings.social.unlink');
    Route::delete('/settings/account', [SettingsController::class, 'deleteAccount'])->name('settings.account.delete');
    Route::post('/settings/export', [DataExportController::class, 'request'])->middleware('throttle:reports')->name('settings.export');
    Route::post('/settings/deactivate', [DataExportController::class, 'deactivate'])->name('settings.deactivate');

    // ─── Administration ───────────────────────────────────────────────────
    Route::post('/admin/stop-impersonate', [Admin\UserManagerController::class, 'stopImpersonate'])->name('admin.stop-impersonate');
    Route::prefix('admin')->name('admin.')->middleware('role:super-admin|admin|moderator')->group(function () {
        Route::get('/', [Admin\DashboardController::class, 'index'])->name('dashboard');
        Route::get('/users', [Admin\UserManagerController::class, 'index'])->name('users.index');
        Route::get('/users/{user}', [Admin\UserManagerController::class, 'show'])->middleware('role:super-admin|admin')->name('users.show');
        // Liste des membres en fichier, et message à tous les membres : administrateurs seulement
        Route::get('/users-export/{format}', [Admin\UserManagerController::class, 'export'])->whereIn('format', ['xlsx', 'pdf'])->middleware('role:super-admin|admin')->name('users.export');
        Route::get('/messages', [Admin\DiffusionController::class, 'index'])->middleware('role:super-admin|admin')->name('messages.index');
        Route::post('/messages', [Admin\DiffusionController::class, 'store'])->middleware(['role:super-admin|admin', 'throttle:10,1'])->name('messages.store');
        Route::post('/users/{user}/ban', [Admin\UserManagerController::class, 'ban'])->name('users.ban');
        Route::post('/users/{user}/unban', [Admin\UserManagerController::class, 'unban'])->name('users.unban');
        Route::post('/users/{user}/role', [Admin\UserManagerController::class, 'role'])->middleware('role:super-admin|admin')->name('users.role');
        Route::post('/users/{user}/verify', [Admin\UserManagerController::class, 'verify'])->name('users.verify');
        Route::post('/users/{user}/warn', [Admin\UserManagerController::class, 'warn'])->name('users.warn');
        Route::post('/users/{user}/impersonate', [Admin\UserManagerController::class, 'impersonate'])->middleware('role:super-admin')->name('users.impersonate');
        Route::delete('/users/{user}', [Admin\UserManagerController::class, 'destroy'])->middleware('role:super-admin|admin')->name('users.destroy');
        Route::get('/moderation', [Admin\ModerationController::class, 'index'])->name('moderation.index');
        Route::post('/reports/{report}/resolve', [Admin\ModerationController::class, 'resolve'])->name('reports.resolve');
        Route::get('/ads', [Admin\AdManagerController::class, 'index'])->name('ads.index');
        Route::post('/ads/{campaign}/approve', [Admin\AdManagerController::class, 'approve'])->name('ads.approve');
        Route::post('/ads/{campaign}/reject', [Admin\AdManagerController::class, 'reject'])->name('ads.reject');
        Route::post('/boosts/{boost}/approve', [Admin\AdManagerController::class, 'approveBoost'])->name('boosts.approve');
        Route::post('/boosts/{boost}/reject', [Admin\AdManagerController::class, 'rejectBoost'])->name('boosts.reject');
        Route::post('/boosts/{boost}/stop', [Admin\AdManagerController::class, 'stopBoost'])->name('boosts.stop');
        Route::get('/groups', [Admin\GroupManagerController::class, 'index'])->name('groups.index');
        Route::post('/groups/{group}/suspend', [Admin\GroupManagerController::class, 'suspend'])->name('groups.suspend');
        Route::post('/groups/{group}/restore', [Admin\GroupManagerController::class, 'restore'])->name('groups.restore');
        Route::delete('/groups/{group}', [Admin\GroupManagerController::class, 'destroy'])->middleware('role:super-admin|admin')->name('groups.destroy');
        Route::get('/pages', [Admin\PageManagerController::class, 'index'])->name('pages.index');
        Route::post('/pages/{page}/suspend', [Admin\PageManagerController::class, 'suspend'])->name('pages.suspend');
        Route::post('/pages/{page}/restore', [Admin\PageManagerController::class, 'restore'])->name('pages.restore');
        Route::delete('/pages/{page}', [Admin\PageManagerController::class, 'destroy'])->middleware('role:super-admin|admin')->name('pages.destroy');
        Route::post('/pages/{page}/verify', [Admin\PageManagerController::class, 'verify'])->middleware('role:super-admin|admin')->name('pages.verify');
        Route::post('/pages/{page}/unverify', [Admin\PageManagerController::class, 'unverify'])->middleware('role:super-admin|admin')->name('pages.unverify');
        // L'argent n'est géré que par les administrateurs, pas par les modérateurs.
        Route::middleware('role:super-admin|admin')->group(function () {
            Route::get('/finance', [Admin\FinanceController::class, 'index'])->name('finance.index');
            Route::get('/marketplace-orders', [Admin\MarketplaceOrderManagerController::class, 'index'])->name('marketplace-orders.index');
            Route::post('/marketplace-orders/{order}/resolve', [Admin\MarketplaceOrderManagerController::class, 'resolve'])->name('marketplace-orders.resolve');
            Route::post('/finance/rates', [Admin\FinanceController::class, 'updateRates'])->name('finance.rates');
            Route::post('/finance/grant', [Admin\FinanceController::class, 'grantCredit'])->middleware('throttle:wallet')->name('finance.grant');
            Route::post('/finance/abonnes/{demande}/valider', [Admin\FinanceController::class, 'approveFollowerPayout'])->name('finance.followers.approve');
            Route::post('/finance/abonnes/{demande}/refuser', [Admin\FinanceController::class, 'rejectFollowerPayout'])->name('finance.followers.reject');
            Route::get('/finance/transactions', [Admin\FinanceController::class, 'transactions'])->name('finance.transactions');
            // Comptabilité : registre de tout ce qu'un membre a payé et de ce que la plateforme garde
            Route::get('/comptabilite', [Admin\ComptabiliteController::class, 'index'])->name('comptabilite.index');
            Route::get('/comptabilite/export', [Admin\ComptabiliteController::class, 'export'])->name('comptabilite.export');
            Route::post('/finance/withdrawals/{withdrawal}/pay', [Admin\FinanceController::class, 'payWithdrawal'])->name('finance.withdrawals.pay');
            Route::get('/verification', [Admin\VerificationManagerController::class, 'index'])->name('verification.index');
            Route::get('/verification/{verification}/document/{key}/{i?}', [Admin\VerificationManagerController::class, 'document'])->whereIn('key', ['id', 'proof'])->whereNumber('i')->name('verification.document');
            Route::post('/verification/{verification}/approve', [Admin\VerificationManagerController::class, 'approve'])->name('verification.approve');
            Route::post('/verification/{verification}/reject', [Admin\VerificationManagerController::class, 'reject'])->name('verification.reject');
            Route::get('/settings', [Admin\AdminSettingsController::class, 'index'])->name('settings.index');
            Route::put('/settings', [Admin\AdminSettingsController::class, 'update'])->name('settings.update');
            Route::post('/settings/reset', [Admin\AdminSettingsController::class, 'reset'])->name('settings.reset');
            Route::get('/sound-library', [Admin\SoundLibraryController::class, 'index'])->name('sound-library.index');
        Route::post('/sound-library', [Admin\SoundLibraryController::class, 'store'])->middleware('throttle:20,1')->name('sound-library.store');
        Route::delete('/sound-library/{sound}', [Admin\SoundLibraryController::class, 'destroy'])->name('sound-library.destroy');
        // Stickers et GIF proposés aux membres
        Route::get('/dotation', [Admin\DotationController::class, 'index'])->name('dotation.index');
        Route::put('/dotation', [Admin\DotationController::class, 'update'])->name('dotation.update');
        Route::get('/stickers', [Admin\StickerController::class, 'index'])->name('stickers.index');
        Route::post('/stickers', [Admin\StickerController::class, 'store'])->name('stickers.store');
        Route::put('/stickers/packs/{pack}', [Admin\StickerController::class, 'update'])->name('stickers.update');
        Route::post('/stickers/packs/{pack}/images', [Admin\StickerController::class, 'addStickers'])->middleware('throttle:20,1')->name('stickers.add');
        Route::delete('/stickers/{sticker}', [Admin\StickerController::class, 'destroySticker'])->name('stickers.destroy');
        Route::get('/payment-providers', [Admin\PaymentProviderController::class, 'index'])->name('payment-providers.index');
            Route::put('/payment-providers/{provider}', [Admin\PaymentProviderController::class, 'update'])->name('payment-providers.update');
            Route::post('/payment-providers/{provider}/test', [Admin\PaymentProviderController::class, 'test'])->middleware('throttle:wallet')->name('payment-providers.test');
            Route::post('/finance/withdrawals/{withdrawal}/retry', [Admin\FinanceController::class, 'retryWithdrawal'])->name('finance.withdrawals.retry');
            Route::post('/finance/withdrawals/{withdrawal}/reject', [Admin\FinanceController::class, 'rejectWithdrawal'])->name('finance.withdrawals.reject');
        });
        Route::get('/appeals', [Admin\AppealManagerController::class, 'index'])->name('appeals.index');
        Route::post('/appeals/{appeal}/decide', [Admin\AppealManagerController::class, 'decide'])->name('appeals.decide');
        Route::get('/announcements', [Admin\AnnouncementController::class, 'index'])->name('announcements.index');
        Route::post('/announcements', [Admin\AnnouncementController::class, 'store'])->name('announcements.store');
        Route::put('/announcements/{announcement}', [Admin\AnnouncementController::class, 'update'])->name('announcements.update');
        Route::delete('/announcements/{announcement}', [Admin\AnnouncementController::class, 'destroy'])->name('announcements.destroy');
        Route::post('/announcements/{announcement}/reafficher', [Admin\AnnouncementController::class, 'unhideForEveryone'])->name('announcements.unhide');
        Route::get('/audit', [Admin\AuditController::class, 'index'])->middleware('role:super-admin|admin')->name('audit.index');
    });

    // ─── Profil public (toujours en DERNIER : capture /{username}) ────────
    Route::get('/{identifier}/friends', [ProfileController::class, 'friends'])->name('profile.friends');
    Route::get('/{identifier}/abonnes', [ProfileController::class, 'followers'])->name('profile.followers');
    Route::get('/{identifier}/abonnements', [ProfileController::class, 'followingList'])->name('profile.following');
    Route::get('/{identifier}/photos', [ProfileController::class, 'photos'])->name('profile.photos');
    Route::get('/{identifier}/videos', [ProfileController::class, 'videos'])->name('profile.videos');
    Route::get('/{identifier}/audios', [ProfileController::class, 'audios'])->name('profile.audios');
    Route::get('/{identifier}/about', [ProfileController::class, 'about'])->name('profile.about');
});

// Profil : ouvert aux visiteurs (contenu public seulement, voir VisiteurController::profile) ; toujours tout à la fin.
Route::middleware('throttle:global')->get('/{identifier}', [ProfileController::class, 'show'])
    ->where('identifier', '[A-Za-z0-9._-]+')
    ->name('profile.show');
