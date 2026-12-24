@extends('layouts.app')
@section('title', $playlist->title.' – Watch')
@section('content')
<div class="max-w-6xl mx-auto px-4 py-6" x-data="{videos: @js($videos->pluck('id')->values()), editing:false, title:@js($playlist->title), desc:@js($playlist->description), privacy:@js($playlist->privacy),
        async save(){ try{ await act('{{ route('watch.playlist.update', $playlist) }}','PUT',{title:this.title,description:this.desc||null,privacy:this.privacy}); location.reload() }catch(e){} },
        async remove(id){ try{ await act('/watch/playlists/{{ $playlist->id }}/videos/'+id,'DELETE'); document.getElementById('pv-'+id).remove(); this.videos=this.videos.filter(v=>v!==id) }catch(e){} },
        async move(id,dir){ const i=this.videos.indexOf(id), j=i+dir; if(j<0||j>=this.videos.length) return; const a=[...this.videos]; [a[i],a[j]]=[a[j],a[i]]; try{ await act('{{ route('watch.playlist.reorder', $playlist) }}','POST',{order:a}); location.reload() }catch(e){} } }">
    <a href="{{ route('watch.index') }}#playlists" class="text-sm text-primary">{{ __('← Watch') }}</a>
    <div class="card card-body mt-3 mb-5">
        <div x-show="!editing">
            <h1 class="text-2xl font-bold">{{ $playlist->title }}</h1>
            <div class="text-sm text-muted">{{ $videos->count() }} vidéo(s) · par {{ $playlist->page?->name ?? $playlist->user->full_name }} · {{ $playlist->privacy === 'public' ? 'Publique' : 'Privée' }}</div>
            @if($playlist->description)<p class="text-sm mt-2">{{ $playlist->description }}</p>@endif
            <div class="flex gap-2 mt-3">
                @if($videos->isNotEmpty())<a href="{{ route('watch.show', $videos->first()).'?list='.$playlist->id }}" class="btn btn-primary btn-sm"><x-icon name="play" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Tout lire') }}</a>@endif
                @if($canManage)
                <button type="button" class="btn btn-ghost btn-sm" x-on:click="editing=true"><x-icon name="pencil" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Modifier') }}</button>
                <button type="button" class="btn btn-ghost btn-sm" style="color:#dc2626" x-on:click="if(confirm('Supprimer cette playlist ? Les vidéos ne sont pas supprimées.')) act('{{ route('watch.playlist.destroy', $playlist) }}','DELETE').then(()=>location.href='{{ route('watch.index') }}#playlists')"><x-icon name="trash" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Supprimer') }}</button>
                @endif
            </div>
        </div>
        @if($canManage)
        <form x-show="editing" x-cloak class="space-y-2" x-on:submit.prevent="save()">
            <input x-model="title" class="input w-full" maxlength="100" required>
            <textarea x-model="desc" class="textarea w-full" rows="2" maxlength="500" placeholder="{{ __('Description') }}"></textarea>
            <select x-model="privacy" class="select w-full"><option value="public">{{ __('Publique') }}</option><option value="private">{{ __('Privée') }}</option></select>
            <div class="flex gap-2"><button class="btn btn-primary btn-sm">{{ __('Enregistrer') }}</button><button type="button" class="btn btn-ghost btn-sm" x-on:click="editing=false">{{ __('Annuler') }}</button></div>
        </form>
        @endif
    </div>

    @if($videos->count())
    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
        @foreach($videos as $video)
        <div id="pv-{{ $video->id }}">
            @include('watch._card', ['video' => $video, 'list' => $playlist->id])
            @if($canManage)
            <div class="flex gap-2 text-xs mt-1">
                <button type="button" class="hover:underline" x-on:click="move({{ $video->id }}, -1)" aria-label="{{ __('Monter') }}">↑</button>
                <button type="button" class="hover:underline" x-on:click="move({{ $video->id }}, 1)" aria-label="{{ __('Descendre') }}">↓</button>
                <button type="button" class="text-red-600 hover:underline ml-auto" x-on:click="remove({{ $video->id }})">{{ __('Retirer') }}</button>
            </div>
            @endif
        </div>
        @endforeach
    </div>
    @else
    <div class="card card-body text-center text-muted py-12">{{ __('Cette playlist est vide.') }}</div>
    @endif
</div>
@endsection
