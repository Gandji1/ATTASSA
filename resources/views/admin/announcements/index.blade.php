@extends('layouts.app')
@section('title','Annonces système')
@section('content')
<div class="max-w-4xl mx-auto px-4 py-6" x-data="announcements()">
    <h1 class="text-2xl font-bold mb-6"><x-icon name="megaphone" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Annonces système') }}</h1>
    <div class="card card-body mb-6">
        <h2 class="font-bold mb-3">{{ __('Nouvelle annonce') }}</h2>
        <form class="space-y-3" x-on:submit.prevent="create($el)">
            <input name="title" class="input-field w-full" placeholder="{{ __('Titre') }}" maxlength="100" required>
            <textarea name="content" rows="3" class="input-field w-full" placeholder="{{ __('Message affiché en bandeau à tous les membres') }}" maxlength="1000" required></textarea>
            <div class="grid grid-cols-3 gap-3">
                <select name="type" class="input-field">@foreach($types as $k=>$l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select>
                <input type="datetime-local" name="starts_at" class="input-field" title="{{ __('Début (optionnel)') }}">
                <input type="datetime-local" name="ends_at" class="input-field" title="{{ __('Fin (optionnel)') }}">
            </div>
            <p x-show="err" x-text="err" class="text-sm" style="color:#dc2626"></p>
            <button class="btn-primary">{{ __('Diffuser') }}</button>
        </form>
    </div>
    <div class="space-y-3">
        @forelse($announcements as $a)
        <div class="card card-body flex flex-wrap items-center gap-3">
            <div class="flex-1 min-w-0">
                <p class="font-semibold">{{ $a->title }} <span class="badge badge-muted">{{ $types[$a->type] ?? $a->type }}</span>
                    @if($a->is_active && (!$a->ends_at || $a->ends_at->isFuture()) && (!$a->starts_at || $a->starts_at->isPast()))<span class="badge badge-success">{{ __('En ligne') }}</span>@else<span class="badge badge-muted">{{ __('Inactive') }}</span>@endif</p>
                <p class="text-sm text-muted">{{ $a->content }}</p>
                <p class="text-xs text-muted">{{ $a->creator?->full_name }} · {{ $a->created_at->diffForHumans() }}@if($a->ends_at) · jusqu'au {{ $a->ends_at->format('d/m/Y H:i') }}@endif</p>
            </div>
            <button class="btn btn-ghost btn-sm" x-on:click="toggle({{ $a->id }}, {{ $a->is_active ? 'false' : 'true' }})">{{ $a->is_active ? 'Désactiver' : 'Activer' }}</button>
            <button class="btn btn-danger btn-sm" x-on:click="remove({{ $a->id }})">{{ __('Supprimer') }}</button>
        </div>
        @empty
        <div class="card text-center py-10 text-muted">{{ __('Aucune annonce.') }}</div>
        @endforelse
    </div>
    <div class="mt-4">{{ $announcements->links() }}</div>
</div>
@push('scripts')
<script>
function announcements(){
    return {err:'',
        async create(form){ this.err=''; const b = Object.fromEntries(new FormData(form).entries()); Object.keys(b).forEach(k=>{ if(b[k]==='') b[k]=null; });
            try { await window.act('{{ route('admin.announcements.store') }}','POST',b,{silent:true}); location.reload(); } catch(e){ this.err=e.message; } },
        async toggle(id, v){ await window.act(`/admin/announcements/${id}`,'PUT',{is_active:v}); location.reload(); },
        async remove(id){ if(!confirm('Supprimer cette annonce ?')) return; await window.act(`/admin/announcements/${id}`,'DELETE'); location.reload(); },
    };
}
</script>
@endpush
@endsection
