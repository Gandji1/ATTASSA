@extends('layouts.app')
@section('title','Archive des stories')
@section('content')
<div class="max-w-4xl mx-auto px-4 py-6" x-data="{sel:[], title:'', msg:'', save(){ fetch('{{ route('highlights.store') }}',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({title:this.title,story_ids:this.sel})}).then(async r=>{const d=await r.json();if(r.ok)location.reload();else this.msg=d.message||'Erreur'}) } }">
    <h1 class="text-2xl font-bold mb-6"><x-icon name="folder" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Archive des stories') }}</h1>
    <p class="text-muted text-sm mb-4">{{ __('Vos stories expirées. Elles ne sont visibles que par vous. Sélectionnez-en pour créer une mise à la une sur votre profil.') }}</p>
    @if($highlights->isNotEmpty())
    <div class="flex flex-wrap gap-2 mb-4">
        @foreach($highlights as $hl)
        <span class="px-3 py-1 rounded-full bg-surface text-sm"><x-icon name="star" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ $hl->title }} ({{ $hl->stories_count }})
            <button type="button" class="ml-1 text-red-600" onclick="if(confirm('Supprimer cette mise à la une ?'))act('{{ route('highlights.destroy',$hl) }}','DELETE').then(()=>location.reload()).catch(()=>{})">✕</button></span>
        @endforeach
    </div>
    @endif
    <div x-show="sel.length" x-cloak class="card card-body mb-4 flex items-center gap-2">
        <input type="text" x-model="title" maxlength="40" placeholder="{{ __('Titre (ex. Voyage)') }}" class="input-field flex-1">
        <button type="button" class="btn-primary" :disabled="!title.trim()" @click="save()">{{ __('Créer (') }}<span x-text="sel.length"></span>)</button>
        <span class="text-sm text-red-600" x-text="msg"></span>
    </div>
    @if($stories->isEmpty())
        <div class="card text-center py-12"><p class="text-muted">{{ __('Aucune story archivée.') }}</p></div>
    @else
    <div class="grid grid-cols-3 md:grid-cols-4 lg:grid-cols-6 gap-3">
        @foreach($stories as $story)
        <div class="aspect-story rounded-xl overflow-hidden relative cursor-pointer hover:opacity-90 transition" :class="sel.includes({{ $story->id }})&&'ring-4 ring-primary'" @click="sel.includes({{ $story->id }})?sel=sel.filter(i=>i!=={{ $story->id }}):sel.push({{ $story->id }})"
             style="background:{{ $story->background_color ?? '#1C1E21' }}">
            @if($story->media_path)
            <img src="{{ $story->media_url }}" class="w-full h-full object-cover">
            @elseif($story->text_content)
            <div class="absolute inset-0 flex items-center justify-center p-2">
                <p class="text-white text-xs text-center font-semibold line-clamp-3">{{ $story->text_content }}</p>
            </div>
            @endif
            <div class="absolute bottom-0 left-0 right-0 bg-black/40 p-1">
                <p class="text-white text-[10px] text-center">{{ $story->created_at->format('d M') }}</p>
            </div>
        </div>
        @endforeach
    </div>
    <div class="mt-4">{{ $stories->links() }}</div>
    @endif
</div>
@endsection
