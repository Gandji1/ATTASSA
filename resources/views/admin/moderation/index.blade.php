@extends('layouts.app')
@section('title','Modération')
@section('content')
<div class="max-w-5xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-6">🚩 Modération</h1>
    <form method="GET" class="card mb-4 flex gap-3">
        <select name="status" class="input-field w-40"><option value="">Tous</option><option value="pending" {{ request('status')==='pending'?'selected':'' }}>En attente</option><option value="resolved" {{ request('status')==='resolved'?'selected':'' }}>Résolus</option><option value="dismissed" {{ request('status')==='dismissed'?'selected':'' }}>Rejetés</option></select>
        <button type="submit" class="btn-primary">Filtrer</button>
    </form>
    <div class="space-y-3">
        @forelse($reports as $report)
        <div class="card">
            <div class="flex items-start justify-between gap-4">
                <div class="flex items-center gap-3">
                    <img src="{{ $report->reporter->avatar_url }}" class="avatar avatar-sm">
                    <div>
                        <p class="font-semibold text-sm">{{ $report->reporter->full_name }} a signalé <strong>{{ class_basename($report->reportable_type) }} #{{ $report->reportable_id }}</strong></p>
                        <p class="text-sm text-muted">{{ $report->reason }}</p>
                        @if($report->description)<p class="text-xs text-muted mt-1">{{ $report->description }}</p>@endif
                        <p class="text-xs text-muted">{{ $report->created_at->diffForHumans() }}</p>
                    </div>
                </div>
                <div>
                    @if($report->status === 'pending')
                    <div class="flex gap-2">
                        <button onclick="fetch('/admin/reports/{{ $report->id }}/resolve',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({action:'dismiss'})}).then(()=>this.closest('.card').remove())" class="text-xs btn-ghost">Rejeter</button>
                        <button onclick="const n=prompt('Note admin :','');fetch('/admin/reports/{{ $report->id }}/resolve',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({action:'warn',note:n})}).then(()=>this.closest('.card').remove())" class="text-xs btn-ghost text-yellow-600">Avertir</button>
                        <button onclick="if(confirm('Supprimer le contenu signalé ?'))fetch('/admin/reports/{{ $report->id }}/resolve',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({action:'remove'})}).then(()=>this.closest('.card').remove())" class="text-xs btn-ghost text-red-600">Supprimer</button>
                    </div>
                    @else
                    <span class="px-2 py-1 text-xs rounded-full {{ $report->status==='resolved'?'bg-green-100 text-green-800':'bg-surface text-muted' }}">{{ ucfirst($report->status) }}</span>
                    @endif
                </div>
            </div>
        </div>
        @empty
        <div class="card text-center py-10 text-muted">Aucun signalement.</div>
        @endforelse
    </div>
    <div class="mt-4">{{ $reports->links() }}</div>
</div>
@endsection
