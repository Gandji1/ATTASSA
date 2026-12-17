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
            'privacy'          => 'in:public,friends,only_me,custom',
            'privacy_custom'   => 'nullable|array',
            'privacy_custom.lists'    => 'nullable|array|max:30',
            'privacy_custom.lists.*'  => 'integer',
            'privacy_custom.except'   => 'nullable|array|max:30',
            'privacy_custom.except.*' => 'integer',
            'comments_disabled'  => 'nullable|boolean',
            'reactions_disabled' => 'nullable|boolean',
            'background_color' => 'nullable|string|max:20',
            'feeling'          => 'nullable|string|max:50',
            'feeling_emoji'    => 'nullable|string|max:10',
            'activity'         => 'nullable|string|max:100',
            'location_name'    => 'nullable|string|max:200',
            'location_lat'     => 'nullable|numeric',
            'location_lng'     => 'nullable|numeric',
            'link_url'         => 'nullable|url',
            'postable_type'    => 'nullable|in:user,group',
            'postable_id'      => 'nullable|integer',
            'scheduled_at'     => 'nullable|date|after:now',
            'attachments'      => 'nullable|array|max:10',
            'attachments.*'    => 'file|max:102400|mimes:jpg,jpeg,png,gif,webp,mp4,mov,webm,mp3,ogg,wav,pdf',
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
