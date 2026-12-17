@extends('layouts.app')
@section('title', ($post->content ? \Illuminate\Support\Str::limit($post->content, 50) : 'Vidéo').' – Watch')
@section('content')
@php $m = $post->media->first(); $qs = $playlist ? '?list='.$playlist->id : ''; @endphp
<div class="max-w-6xl mx-auto px-4 py-6" x-data="watchShow({{ $post->id }}, @js($saved), {{ (int) $resumeAt }}, @js($nextId ? route('watch.show', $nextId).$qs : null))">
    <a href="{{ $playlist ? route('watch.playlist', $playlist) : route('watch.index') }}" class="text-sm text-primary">← {{ $playlist ? $playlist->title : 'Watch' }}</a>
    <div class="grid lg:grid-cols-3 gap-6 mt-3">
        <div class="lg:col-span-2">
            <div class="video-wrapper bg-black rounded-lg overflow-hidden aspect-16-9">
                @if($m)
                <video x-ref="player" src="{{ $m->url }}" @if($m->thumbnail_url) poster="{{ $m->thumbnail_url }}" @endif controls autoplay playsinline class="w-full h-full"
                       x-on:loadedmetadata="resume()" x-on:timeupdate.throttle.10000ms="report(false)" x-on:pause="report(false)" x-on:ended="ended()"></video>
                @else
                <div class="w-full h-full flex items-center justify-center text-white">Vidéo indisponible</div>
                @endif
            </div>
            <div class="text-sm text-muted mt-2">{{ number_format($post->views_count) }} vues</div>

            <div class="flex flex-wrap items-center gap-2 mt-3 pb-3">
                <button type="button" class="btn btn-ghost" x-on:click="toggleSave()" x-text="saved ? '★ Enregistrée' : '☆ Enregistrer'"></button>
                <div class="relative" x-data="{open:false, lists:[], title:'', async load(){ this.lists = await act('{{ route('watch.playlists.mine') }}?post={{ $post->id }}','GET',null,{silent:true}); },
                        async toggle(l){ try{ if(l.has){ await act('/watch/playlists/'+l.id+'/videos/{{ $post->id }}','DELETE') } else { await act('/watch/playlists/'+l.id+'/add','POST',{post_id:{{ $post->id }}}) } l.has=!l.has; toast(l.has?'Ajoutée à la playlist':'Retirée de la playlist','success') }catch(e){} },
                        async create(){ if(!this.title.trim()) return; try{ const p=await act('{{ route('watch.playlists.store') }}','POST',{title:this.title}); await act('/watch/playlists/'+p.id+'/add','POST',{post_id:{{ $post->id }}}); this.title=''; await this.load(); toast('Playlist créée','success') }catch(e){} } }"
                     x-on:click.outside="open=false">
                    <button type="button" class="btn btn-ghost" x-on:click="open=!open; if(open) load()">➕ Playlist</button>
                    <div x-show="open" x-cloak class="dropdown-menu p-3 space-y-2" style="min-width:16rem">
                        <template x-for="l in lists" :key="l.id"><label class="flex items-center gap-2 text-sm cursor-pointer"><input type="checkbox" :checked="l.has" x-on:change="toggle(l)"><span x-text="l.title"></span></label></template>
                        <p class="text-xs text-muted" x-show="!lists.length">Aucune playlist.</p>
                        <div class="flex gap-1"><input x-model="title" class="input w-full text-sm" placeholder="Nouvelle playlist" maxlength="100" x-on:keydown.enter.prevent="create()"><button type="button" class="btn btn-primary btn-sm" x-on:click="create()">OK</button></div>
                    </div>
                </div>
                @if($prevId)<a href="{{ route('watch.show', $prevId).$qs }}" class="btn btn-ghost">⏮ Précédente</a>@endif
                @if($nextId)<a href="{{ route('watch.show', $nextId).$qs }}" class="btn btn-ghost">Suivante ⏭</a>@endif
            </div>

            {{-- Auteur, texte, réactions, commentaires, partage : même carte que partout (sans relire la vidéo) --}}
            @include('components.post-card', ['post' => $post, 'hideMedia' => true])
        </div>

        <div>
            <h2 class="font-bold mb-3">À suivre</h2>
            <div class="space-y-4">
                @forelse($related as $video)@include('watch._card', ['video'=>$video])@empty<p class="text-sm text-muted">Aucune autre vidéo.</p>@endforelse
            </div>
        </div>
    </div>
</div>
@push('scripts')
<script>
function watchShow(id, saved, resumeAt, nextUrl){
    return { saved, resumeAt, nextUrl, _last: 0,
        resume(){ const v=this.$refs.player; if(v && this.resumeAt>0 && this.resumeAt < v.duration - 5){ v.currentTime=this.resumeAt; } },
        report(done){ const v=this.$refs.player; if(!v) return; const s=Math.floor(v.currentTime); if(!done && Math.abs(s-this._last)<3) return; this._last=s;
            fetch('/watch/'+id+'/progress',{method:'POST',keepalive:true,headers:{'X-CSRF-TOKEN':window.csrfToken,'Accept':'application/json','Content-Type':'application/json'},body:JSON.stringify({seconds:s,completed:!!done})}).catch(()=>{}) },
        ended(){ this.report(true); if(this.nextUrl) setTimeout(()=>location.href=this.nextUrl, 1500); },
        async toggleSave(){ try{ await act('/watch/'+id+'/save', this.saved ? 'DELETE' : 'POST'); this.saved=!this.saved; }catch(e){} } };
}
</script>
@endpush
@endsection
