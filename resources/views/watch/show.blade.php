@extends('layouts.app')
@section('no_back', true)
@section('title', ($post->content ? \Illuminate\Support\Str::limit($post->content, 50) : 'Vidéo').' – Watch')
@section('content')
@php $m = $post->media->first(); $qs = $playlist ? '?list='.$playlist->id : ''; @endphp
<div class="max-w-6xl mx-auto px-4 py-6" x-data="watchShow({{ $post->id }}, @js($saved), {{ (int) $resumeAt }}, @js($nextId ? route('watch.show', $nextId).$qs : null), @js($preroll ? ['id' => $preroll['ad']->id, 'skip' => (int) config('monetization.ads.video_skip_after')] : null))">
    <a href="{{ $playlist ? route('watch.playlist', $playlist) : route('watch.index') }}" class="text-sm text-primary">← {{ $playlist ? $playlist->title : 'Watch' }}</a>
    <div class="grid lg:grid-cols-3 gap-6 mt-3">
        <div class="lg:col-span-2">
            <div class="video-wrapper bg-black rounded-lg overflow-hidden aspect-16-9">
                @if($m)
                <video x-ref="player" data-watch-post="{{ $post->id }}" src="{{ $m->url }}" @if($m->thumbnail_url) poster="{{ $m->thumbnail_url }}" @endif controls @unless($preroll) autoplay @endunless playsinline @unless($post->allow_download) controlsList="nodownload noremoteplayback" disablepictureinpicture oncontextmenu="return false" @endunless class="w-full h-full"
                       x-on:loadedmetadata="resume()" x-on:timeupdate.throttle.10000ms="report(false)" x-on:pause="report(false)" x-on:ended="ended()"></video>
                @if($preroll)
                @php $pAd = $preroll['ad']; $pAdv = $pAd->adSet->campaign->user; @endphp
                {{-- Publicité avant une vidéo populaire : ignorable après quelques secondes --}}
                <div class="absolute inset-0 z-10 bg-black" x-show="adActive" x-cloak>
                    <video x-ref="adVideo" src="{{ media_url($pAd->media[0]) }}" autoplay muted playsinline class="w-full h-full object-contain"
                           x-on:playing.once="adPlaying()" x-on:timeupdate="adTick()" x-on:ended="adDone()" x-on:error="adDone()"></video>
                    <span class="absolute top-2 left-2 text-xs bg-black/70 text-white px-2 py-1 rounded">Publicité · {{ $pAdv->full_name }}</span>
                    @if($pAd->destination_url)
                    <a href="{{ route('ads.click', ['kind' => 'ad', 'id' => $pAd->id]) }}" target="_blank" rel="nofollow noopener" class="absolute bottom-3 left-3 btn btn-primary text-sm">{{ $pAd->cta_button ?: 'En savoir plus' }}</a>
                    @endif
                    <button type="button" class="absolute bottom-3 right-3 text-sm bg-black/70 text-white px-3 py-2 rounded" :disabled="adLeft > 0" x-on:click="adDone()"
                            x-text="adLeft > 0 ? 'Ignorer dans ' + adLeft + ' s' : 'Ignorer la pub ⏭'"></button>
                </div>
                @endif
                @else
                <div class="w-full h-full flex items-center justify-center text-white">{{ __('Vidéo indisponible') }}</div>
                @endif
            </div>
            <div class="text-sm text-muted mt-2">{{ number_format($post->total_views) }} vues</div>

            <div class="flex flex-wrap items-center gap-2 mt-3 pb-3">
                <button type="button" class="btn btn-ghost" x-on:click="toggleSave()" x-text="saved ? 'Favori ✓' : trad('Favori')"></button>
                <div class="relative" x-data="{open:false, lists:[], title:'', async load(){ this.lists = await act('{{ route('watch.playlists.mine') }}?post={{ $post->id }}','GET',null,{silent:true}); },
                        async toggle(l){ try{ if(l.has){ await act('/watch/playlists/'+l.id+'/videos/{{ $post->id }}','DELETE') } else { await act('/watch/playlists/'+l.id+'/add','POST',{post_id:{{ $post->id }}}) } l.has=!l.has; toast(l.has?'Ajoutée à la playlist':'Retirée de la playlist','success') }catch(e){} },
                        async create(){ if(!this.title.trim()) return; try{ const p=await act('{{ route('watch.playlists.store') }}','POST',{title:this.title}); await act('/watch/playlists/'+p.id+'/add','POST',{post_id:{{ $post->id }}}); this.title=''; await this.load(); toast('Playlist créée','success') }catch(e){} } }"
                     x-on:click.outside="open=false">
                    <button type="button" class="btn btn-ghost" x-on:click="open=!open; if(open) load()"><x-icon name="plus" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Playlist') }}</button>
                    <div x-show="open" x-cloak class="dropdown-menu p-3 space-y-2" style="min-width:16rem">
                        <template x-for="l in lists" :key="l.id"><label class="flex items-center gap-2 text-sm cursor-pointer"><input type="checkbox" :checked="l.has" x-on:change="toggle(l)"><span x-text="l.title"></span></label></template>
                        <p class="text-xs text-muted" x-show="!lists.length">{{ __('Aucune playlist.') }}</p>
                        <div class="flex gap-1"><input x-model="title" class="input w-full text-sm" placeholder="{{ __('Nouvelle playlist') }}" maxlength="100" x-on:keydown.enter.prevent="create()"><button type="button" class="btn btn-primary btn-sm" x-on:click="create()">{{ __('OK') }}</button></div>
                    </div>
                </div>
                @if($prevId)<a href="{{ route('watch.show', $prevId).$qs }}" class="btn btn-ghost">{{ __('⏮ Précédente') }}</a>@endif
                @if($nextId)<a href="{{ route('watch.show', $nextId).$qs }}" class="btn btn-ghost">{{ __('Suivante ⏭') }}</a>@endif
            </div>

            {{-- Auteur, texte, réactions, commentaires, partage : même carte que partout (sans relire la vidéo) --}}
            @include('components.post-card', ['post' => $post, 'hideMedia' => true])
        </div>

        <div>
            <h2 class="font-bold mb-3">{{ __('À suivre') }}</h2>
            <div class="space-y-4">
                @forelse($related as $video)@include('watch._card', ['video'=>$video])@empty<p class="text-sm text-muted">{{ __('Aucune autre vidéo.') }}</p>@endforelse
            </div>
        </div>
    </div>
</div>
@push('scripts')
<script>
function watchShow(id, saved, resumeAt, nextUrl, preroll){
    return { saved, resumeAt, nextUrl, _last: 0, adActive: !!preroll, adLeft: preroll ? preroll.skip : 0, _adSeen: false,
        adPlaying(){ if(this._adSeen||!preroll) return; this._adSeen=true;
            fetch('/ads/ad/'+preroll.id+'/impression',{method:'POST',headers:{'X-CSRF-TOKEN':window.csrfToken,'Accept':'application/json'}}).catch(()=>{}); },
        adTick(){ const v=this.$refs.adVideo; if(v&&preroll) this.adLeft=Math.max(0, Math.ceil(preroll.skip - v.currentTime)); },
        adDone(){ if(!this.adActive) return; this.adActive=false; const a=this.$refs.adVideo; if(a) a.pause(); const v=this.$refs.player; if(v){ v.play().catch(()=>{}); } },
        resume(){ const v=this.$refs.player; if(v && this.resumeAt>0 && this.resumeAt < v.duration - 5){ v.currentTime=this.resumeAt; } },
        report(done){ const v=this.$refs.player; if(!v) return; const s=Math.floor(v.currentTime); if(!done && Math.abs(s-this._last)<3) return; this._last=s;
            fetch('/watch/'+id+'/progress',{method:'POST',keepalive:true,headers:{'X-CSRF-TOKEN':window.csrfToken,'Accept':'application/json','Content-Type':'application/json'},body:JSON.stringify({seconds:s,completed:!!done})}).catch(()=>{}) },
        ended(){ this.report(true); if(this.nextUrl) setTimeout(()=>location.href=this.nextUrl, 1500); },
        async toggleSave(){ try{ await act('/watch/'+id+'/save', this.saved ? 'DELETE' : 'POST'); this.saved=!this.saved; }catch(e){} } };
}
</script>
@endpush
@endsection
