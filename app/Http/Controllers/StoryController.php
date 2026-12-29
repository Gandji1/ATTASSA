<?php
namespace App\Http\Controllers;

use App\Events\MessageSent;
use App\Models\Conversation;
use App\Models\Story;
use App\Models\StoryReply;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class StoryController extends Controller
{
    public function index()
    {
        return view('stories.create');
    }

    public function create()
    {
        return view('stories.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'type'             => 'required|in:photo,image,video,text',
            'shared_post_id'   => 'nullable|integer|exists:posts,id',
            'media'            => ['required_unless:type,text', 'nullable', 'file', 'mimes:jpg,jpeg,png,gif,webp,mp4,mov,webm', 'max:'.(\App\Services\MediaService::limits()['video'] * 1024),
                // Les vidéos sont recodées ensuite ; une image reste limitée à 50 Mo
                function ($attr, $file, $fail) { if (str_starts_with((string) $file->getMimeType(), 'image/') && $file->getSize() > 50 * 1048576) $fail('Cette image dépasse 50 Mo.'); }],
            // Un texte est exigé pour une story texte, sauf si elle porte une publication partagée
            'text_content'     => ['nullable', 'string', 'max:500', \Illuminate\Validation\Rule::requiredIf(
                fn () => $request->input('type') === 'text' && ! $request->filled('shared_post_id'))],
            'background_color' => ['nullable', 'string', 'max:20', 'regex:/^#[0-9a-fA-F]{3,8}$/'],
            'text_color'       => ['nullable', 'string', 'max:20', 'regex:/^#[0-9a-fA-F]{3,8}$/'],
            'privacy'          => 'nullable|in:public,friends,only_me',
            'allow_reshare'    => 'nullable|boolean',
        ]);

        // Partage d'une publication dans la story : seulement une publication que l'on a le droit de voir,
        // et jamais un contenu réservé aux adultes (il ne sort pas de son cadre).
        $partage = null;
        if (! empty($data['shared_post_id'])) {
            $partage = \App\Models\Post::visibleTo(Auth::user())->where('posts.id', $data['shared_post_id'])->first();
            abort_unless($partage, 404, 'Cette publication ne peut pas être partagée.');
            abort_if((bool) $partage->is_sensitive, 422, "Un contenu réservé aux adultes ne se partage pas dans une story.");
        }

        $story = Auth::user()->stories()->create([
            'shared_post_id'   => $partage?->id,
            'type'             => $data['type'] === 'image' ? 'photo' : $data['type'],
            'media_path'       => $request->hasFile('media') ? app(\App\Services\ImageProcessor::class)->storePath($request->file('media'), 'stories', 'story') : null,
            'text_content'     => $data['text_content'] ?? null,
            'background_color' => $data['background_color'] ?? null,
            'text_color'       => $data['text_color'] ?? null,
            // Un statut est public par défaut : il est fait pour être vu de tous, pas des seuls amis.
            'privacy'          => $data['privacy'] ?? 'public',
            'allow_reshare'    => $request->boolean('allow_reshare', true),
            'expires_at'       => now()->addDay(),
        ]);

        \App\Services\FeedService::forgetStories(Auth::id());

        if ($story->type === 'video' && \App\Jobs\ProcessStoredVideoJob::isVideoPath($story->media_path)) {
            \App\Jobs\ProcessStoredVideoJob::dispatch(Story::class, $story->id)->afterCommit();
        }

        return $request->expectsJson()
            ? response()->json(['story' => $story->load('user')], 201)
            : redirect()->route('feed.index')->with('success', 'Story publiée pour 24 h.');
    }

    /** Enregistre la vue (une seule par membre) si la story lui est accessible. */
    public function view(Story $story)
    {
        $me = Auth::user();
        abort_unless($story->canBeViewedBy($me), 403);

        if ($story->user_id !== $me->id) {
            $nouvelle = DB::table('story_views')->insertOrIgnore(['story_id' => $story->id, 'user_id' => $me->id, 'viewed_at' => now()]) === 1;
            if ($nouvelle) {
                $story->increment('views_count');
                \App\Services\FeedService::forgetStories($story->user_id);   // l'auteur voit le nombre à jour
            }
        }
        return response()->json(['ok' => true, 'views_count' => $story->fresh()->views_count]);
    }

    /**
     * Réponse (texte ou emoji) à une story : arrive comme message privé à l'auteur, avec un renvoi vers la story.
     */
    public function reply(Request $request, Story $story)
    {
        $me = Auth::user();
        $data = $request->validate(['content' => 'required_without:emoji|nullable|string|max:1000', 'emoji' => 'nullable|string|max:20']);
        abort_unless($story->canBeViewedBy($me), 403);
        abort_if($story->user_id === $me->id, 422, 'Vous ne pouvez pas répondre à votre propre story.');

        $data['content'] = app(\App\Services\WordFilterService::class)->apply($data['content'] ?? null);
        $conv = Conversation::privateBetween($me, $story->user);
        $texte = ($data['emoji'] ?? null)
            ? "{$data['emoji']} a réagi à votre story"
            : "↩ Réponse à votre story : {$data['content']}";

        $message = $conv->messages()->create(['sender_id' => $me->id, 'type' => 'text', 'content' => $texte, 'sent_at' => now()]);
        StoryReply::create(['story_id' => $story->id, 'user_id' => $me->id, 'message_id' => $message->id, 'emoji' => $data['emoji'] ?? null]);

        broadcast(new MessageSent($message->load('sender')))->toOthers();
        $story->user->notify(new \App\Notifications\StoryReplied($me, $story, $texte));

        return response()->json(['ok' => true, 'conversation_id' => $conv->id], 201);
    }

    /**
     * Ajoute le statut d'une autre personne au mien, pour 24 h, avec la mention de son auteur. Le fichier n'est pas
     * recopié : si l'auteur supprime son statut, les repartages disparaissent avec lui.
     */
    public function reshare(Story $story)
    {
        $me = Auth::user();
        abort_unless($story->canBeViewedBy($me), 403);
        $origine = $story->reshared_story_id ? $story->origine : $story;
        abort_unless($origine && $origine->canBeReshared($me), 403, __('Ce statut ne peut pas être repartagé.'));

        $deja = Story::where('user_id', $me->id)->where('reshared_story_id', $origine->id)->where('expires_at', '>', now())->exists();
        if (! $deja) {
            $me->stories()->create([
                'reshared_story_id' => $origine->id,
                'shared_post_id'    => $origine->shared_post_id,
                'type'              => $origine->type,
                'text_content'      => $origine->text_content,
                'background_color'  => $origine->background_color,
                'text_color'        => $origine->text_color,
                'privacy'           => 'public',
                'expires_at'        => now()->addDay(),
            ]);
            \App\Services\FeedService::forgetStories($me->id);
        }

        return response()->json(['ok' => true], $deja ? 200 : 201);
    }

    /** Liste des personnes ayant vu une story, et leurs réponses (réservé à son auteur). */
    public function viewers(Story $story)
    {
        abort_unless($story->user_id === Auth::id(), 403);
        $viewers = $story->views()->with('user')->latest('viewed_at')->paginate(50);
        $replies = $story->replies()->with('user', 'message')->latest()->get();

        if (request()->expectsJson()) {
            return response()->json([
                'total'   => $viewers->total(),
                'viewers' => $viewers->getCollection()->filter(fn ($v) => $v->user)->map(fn ($v) => [
                    'nom' => $v->user->full_name, 'avatar' => $v->user->avatar_url, 'url' => route('profile.show', $v->user->username),
                    'quand' => $v->viewed_at?->diffForHumans(),
                    'reponse' => ($r = $replies->firstWhere('user_id', $v->user_id)) ? ($r->emoji ?: $r->message?->content) : null,
                ])->values(),
            ]);
        }

        return view('stories.viewers', compact('story', 'viewers', 'replies'));
    }

    public function archive()
    {
        $stories = Auth::user()->stories()->withTrashed()->latest()->paginate(30);
        $highlights = Auth::user()->storyHighlights()->withCount('stories')->get();
        return view('stories.archive', compact('stories', 'highlights'));
    }

    public function destroy(Story $story)
    {
        abort_unless($story->user_id === Auth::id(), 403);
        // Les repartages de ce statut disparaissent avec lui
        foreach (Story::where('reshared_story_id', $story->id)->get() as $repartage) {
            $repartage->delete();
            \App\Services\FeedService::forgetStories($repartage->user_id);
        }
        $story->delete();
        \App\Services\FeedService::forgetStories(Auth::id());
        return response()->json(['ok' => true]);
    }
}
