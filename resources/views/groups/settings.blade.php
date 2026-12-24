@extends('layouts.app')
@section('title', $group->name.' — Paramètres')
@section('content')
<div class="max-w-2xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-6"><x-icon name="settings" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Paramètres du groupe') }}</h1>
    <div class="space-y-4">
        {{-- Photo et couverture --}}
        <div class="card card-body space-y-3" data-group-images>
            <h3 class="font-bold">{{ __('Photo et couverture') }}</h3>
            <div class="relative rounded-xl overflow-hidden bg-gray-100">
                <img src="{{ $group->cover_url }}" alt="" class="w-full object-cover" style="aspect-ratio:820/312" data-img="cover">
                <button type="button" class="absolute bottom-2 right-2 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white/90 text-sm font-semibold shadow" data-edit-cover x-data
                        x-on:click="window.dispatchEvent(new CustomEvent('edit-image',{detail:{kind:'cover',url:'{{ route('groups.cover', $group) }}',removeUrl:'{{ route('groups.cover.remove', $group) }}',hasImage:@js((bool) $group->cover_photo)}}))"><x-icon name="camera" class="w-4 h-4" /> {{ __('Modifier la couverture') }}</button>
                <div class="absolute left-4 bottom-0 translate-y-1/2"><img src="{{ $group->avatar_url }}" alt="" class="w-20 h-20 rounded-xl border-4 border-white shadow object-cover bg-white" data-img="avatar"></div>
            </div>
            <div class="pt-8"><button type="button" class="btn-ghost inline-flex items-center gap-1.5" data-edit-avatar x-data
                    x-on:click="window.dispatchEvent(new CustomEvent('edit-image',{detail:{kind:'avatar',url:'{{ route('groups.avatar', $group) }}',removeUrl:'{{ route('groups.avatar.remove', $group) }}',hasImage:@js((bool) $group->avatar)}}))"><x-icon name="camera" class="w-4 h-4" /> {{ __('Modifier la photo du groupe') }}</button></div>
        </div>
        @include('partials.image-editor')

        {{-- Informations, confidentialité, adhésion, règles --}}
        <form class="card card-body space-y-4" data-group-settings
              x-data="{busy:false,err:'',privacy:'{{ $group->privacy }}',approval:'{{ $group->approval }}'}"
              x-on:submit.prevent="busy=true;err='';const f=$event.target;const lines=v=>v.split('\n').map(l=>l.trim()).filter(Boolean);
                  act('{{ route('groups.update', $group) }}','PUT',{name:f.name.value,description:f.description.value||null,category:f.category.value||null,location:f.location.value||null,privacy,approval,rules:lines(f.rules.value),questions:lines(f.questions.value)},{silent:true}).then(()=>toast('Paramètres enregistrés','success')).catch(e=>err=e.message||'Erreur').finally(()=>busy=false)">
            <h3 class="font-bold">{{ __('Informations générales') }}</h3>
            <div><label class="text-sm font-medium text-muted mb-1 block">{{ __('Nom du groupe') }}</label><input type="text" name="name" value="{{ $group->name }}" class="input-field" maxlength="100" required></div>
            <div><label class="text-sm font-medium text-muted mb-1 block">{{ __('Description') }}</label><textarea name="description" class="textarea-field" rows="3" maxlength="3000">{{ $group->description }}</textarea></div>
            <div class="grid md:grid-cols-2 gap-3">
                <div><label class="text-sm font-medium text-muted mb-1 block">{{ __('Catégorie') }}</label><input type="text" name="category" value="{{ $group->category }}" class="input-field" maxlength="80" placeholder="{{ __('Musique, Sport, Technologie…') }}"></div>
                <div><label class="text-sm font-medium text-muted mb-1 block">{{ __('Lieu') }}</label><input type="text" name="location" value="{{ $group->location }}" class="input-field" maxlength="150" placeholder="{{ __('Ville, pays…') }}"></div>
            </div>

            <h3 class="font-bold pt-2">{{ __('Confidentialité') }}</h3>
            <div class="space-y-2" data-group-privacy>
                @foreach(['public' => ['Public', 'Tout le monde voit le groupe, ses membres et ses publications.'], 'private' => ['Privé', 'Tout le monde trouve le groupe ; seuls les membres voient les publications.'], 'secret' => ['Secret', 'Seuls les membres voient le groupe : il n\'apparaît pas dans la recherche.']] as $k => [$l, $d])
                <label class="flex items-start gap-2 p-2 rounded-lg border cursor-pointer" :class="privacy==='{{ $k }}' ? 'border-primary bg-primary/5' : ''" style="border-color:var(--c-border)"><input type="radio" name="privacy" value="{{ $k }}" x-model="privacy" class="mt-1"><span><span class="font-semibold text-sm">{{ __($l) }}</span><br><span class="text-xs text-muted">{{ $d }}</span></span></label>
                @endforeach
                <p class="text-xs text-muted" x-show="privacy==='public' && '{{ $group->privacy }}' !== 'public'" x-cloak>{{ __('Un groupe de plus de 5 000 membres ne peut plus passer en public.') }}</p>
            </div>

            <h3 class="font-bold pt-2">{{ __('Adhésion') }}</h3>
            <div class="space-y-2" data-group-approval>
                <label class="flex items-center gap-2 text-sm"><input type="radio" value="auto" x-model="approval"> {{ __('Tout le monde peut rejoindre tout de suite') }}</label>
                <label class="flex items-center gap-2 text-sm"><input type="radio" value="manual" x-model="approval"> {{ __('Les administrateurs approuvent chaque demande') }}</label>
            </div>
            <div><label class="text-sm font-medium text-muted mb-1 block">{{ __('Questions aux nouveaux membres (une par ligne, 3 au maximum)') }}</label>
                <textarea name="questions" class="textarea-field" rows="3" placeholder="{{ __('Pourquoi voulez-vous rejoindre ce groupe ?') }}">{{ is_array($group->questions) ? implode("\n", $group->questions) : '' }}</textarea></div>

            <div><label class="text-sm font-medium text-muted mb-1 block">{{ __('Règles du groupe (une par ligne)') }}</label>
                <textarea name="rules" class="textarea-field" rows="4" placeholder="{{ __('Listez les règles de votre groupe…') }}">{{ is_array($group->rules) ? implode("\n", $group->rules) : $group->rules }}</textarea>
            </div>
            <p class="text-sm text-red-600" x-show="err" x-cloak x-text="err"></p>
            <button type="submit" class="btn-primary" :disabled="busy">{{ __('Enregistrer') }}</button>
        </form>
        @if($group->user_id === auth()->id())
        <div class="card card-body">
            <h3 class="font-bold mb-4 text-red-600">{{ __('Zone de danger') }}</h3>
            <button onclick="if(confirm('Supprimer définitivement ce groupe ? Cette action est irréversible.'))act('/groups/{{ $group->slug }}','DELETE').then(()=>window.location='/groups').catch(()=>{})" class="btn-ghost text-red-600 border border-red-200"><x-icon name="trash" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Supprimer le groupe') }}</button>
        </div>
        @endif
    </div>
</div>
@endsection
