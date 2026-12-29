<?php
namespace App\Http\Requests\Post;
use Illuminate\Foundation\Http\FormRequest;

class CreatePostRequest extends FormRequest
{
    public function authorize(): bool { return auth()->check(); }

    public function rules(): array
    {
        return [
            'content'          => 'nullable|string|max:63206',
            'privacy'          => 'in:public,friends,only_me,custom,page_followers',
            'privacy_custom'   => 'nullable|array',
            'privacy_custom.lists'    => 'nullable|array|max:30',
            'privacy_custom.lists.*'  => 'integer',
            'privacy_custom.except'   => 'nullable|array|max:30',
            'privacy_custom.except.*' => 'integer',
            'comments_disabled'  => 'nullable|boolean',
            'allow_download'     => 'nullable|boolean',   // l'auteur autorise (1) ou non (0) le téléchargement de ses fichiers
            'reactions_disabled' => 'nullable|boolean',
            'is_sensitive'       => 'nullable|boolean',   // « contenu réservé aux adultes » coché par l'auteur
            'video_quality'      => 'nullable|in:standard,'.implode(',', array_keys(config('media.video.qualites'))),
            // Sujet de la publication (Sport, Musique, Business…) : sert à la découverte par sujet et au ciblage
            'category'           => 'nullable|string|in:'.implode(',', array_keys(config('targeting.interests'))),
            'background_color' => 'nullable|string|max:20',
            'feeling'          => 'nullable|string|max:50',
            'feeling_emoji'    => 'nullable|string|max:10',
            'activity'         => 'nullable|string|max:100',
            'location_name'    => 'nullable|string|max:200',
            'location_lat'     => 'nullable|numeric',
            'location_lng'     => 'nullable|numeric',
            'link_url'         => 'nullable|url',
            'postable_type'    => 'nullable|in:user,group,page',
            'subscribers_only' => 'nullable|boolean',
            'postable_id'      => 'nullable|integer',
            'group_section_id' => 'nullable|integer',
            'poll_options'     => 'nullable|array|max:6',
            'poll_options.*'   => 'nullable|string|max:100',
            'poll_ends_at'     => 'nullable|date|after:now|before:+1 year',
            'poll_multiple'    => 'nullable|boolean',
            'scheduled_at'     => 'nullable|date|after:now',
            'attachments'      => 'nullable|array|max:'.\App\Services\MediaService::limits()['files'],
            // Photos, vidéos (dont l'enregistrement caméra), tous formats audio, PDF. Jusqu'à 1000 Mo (envoyés par morceaux, puis recodés).
            'attachments.*'    => ['file', 'max:1024000', function ($attr, $file, $fail) {
                if (! $file instanceof \Illuminate\Http\UploadedFile || ! \App\Services\MediaService::isAccepted($file)) {
                    $fail('Format de fichier non pris en charge (photo, vidéo, audio ou PDF).');
                    return;
                }
                // Tailles maximales réglées par l'administration (Paramètres → Médias)
                $limits = \App\Services\MediaService::limits();
                $isImage = str_starts_with((string) $file->getMimeType(), 'image/');
                $max = $isImage ? $limits['image'] : $limits['video'];
                if ($file->getSize() > $max * 1048576) {
                    $fail(($isImage ? 'Cette image dépasse ' : 'Ce fichier dépasse ').$max.' Mo.');
                }
            }],
            // Pochette (miniature) d'une publication audio
            'audio_cover'      => 'nullable|file|mimes:jpg,jpeg,png,webp|max:10240',
            // Vidéo : partie à garder (secondes), choisie sur la barre de découpe avant la publication
            'trim_start'       => 'nullable|numeric|min:0|max:86400',
            'trim_end'         => 'nullable|numeric|gt:trim_start|max:86400',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            // Publier dans un groupe : membre approuvé et non exclu, sinon refus.
            if ($this->input('postable_type') === 'group') {
                $group = \App\Models\Group::find($this->input('postable_id'));
                if (!$group || !$group->isMember(auth()->id())) {
                    $v->errors()->add('postable_id', 'Vous devez être membre de ce groupe pour y publier.');
                } elseif ($group->isBanned(auth()->id())) {
                    $v->errors()->add('postable_id', 'Vous êtes exclu de ce groupe.');
                }
            }

            // Sondage : la question est le texte de la publication, au moins deux options distinctes
            if ($this->has('poll_options')) {
                $opts = collect($this->input('poll_options', []))->map(fn ($o) => trim((string) $o))->filter()->map(fn ($o) => mb_strtolower($o));
                if ($opts->count() < 2 || $opts->unique()->count() !== $opts->count()) {
                    $v->errors()->add('poll_options', 'Un sondage demande au moins deux options différentes.');
                }
                if (! filled(trim((string) $this->input('content'))) || mb_strlen(trim((string) $this->input('content'))) > 255) {
                    $v->errors()->add('content', 'La question du sondage est obligatoire (255 caractères maximum).');
                }
            }

            // Rubrique de groupe : doit appartenir au groupe où l'on publie
            if ($this->filled('group_section_id')) {
                $ok = $this->input('postable_type') === 'group'
                    && \App\Models\GroupSection::where('id', $this->input('group_section_id'))->where('group_id', $this->input('postable_id'))->exists();
                if (! $ok) $v->errors()->add('group_section_id', 'Rubrique invalide pour ce groupe.');
            }

            // Publier au nom d'une page : rôle éditeur/administrateur, page non bannie
            if ($this->input('postable_type') === 'page') {
                $page = \App\Models\Page::find($this->input('postable_id'));
                if (! $page || ! auth()->user()->can('publish', $page)) {
                    $v->errors()->add('postable_id', 'Vous ne pouvez pas publier au nom de cette page.');
                } elseif ($this->boolean('subscribers_only') && ! $page->hasPaidSubscription()) {
                    $v->errors()->add('subscribers_only', 'Cette page n\'a pas d\'abonnement payant.');
                } elseif (! in_array($this->input('privacy', 'public'), ['public', 'page_followers'], true)) {
                    $v->errors()->add('privacy', 'Une publication de page est publique ou réservée aux abonnés de la page.');
                }
            } elseif ($this->boolean('subscribers_only')) {
                $v->errors()->add('subscribers_only', 'Seules les pages à abonnement payant peuvent réserver une publication aux abonnés.');
            }

            // ATTENTION : utiliser input(), pas $this->content ni $this->link_url.
            // FormRequest hérite de Symfony\Component\HttpFoundation\Request, qui
            // possède une propriété protégée $content : $this->content renvoie donc
            // NULL au lieu du champ envoyé, et toute publication était jugée vide.
            if (!trim((string) $this->input('content')) && !$this->hasFile('attachments') && !$this->input('link_url')) {
                $v->errors()->add('content', 'La publication ne peut pas être vide.');
            }
        });
    }
}
