@extends('layouts.app')
@section('title','Journal d\'activité')
@section('content')
<div class="max-w-3xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-6"><x-icon name="list" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Journal d'activité</h1>
    <div class="card card-body">
        <p class="text-sm text-muted mb-4">Toutes vos activités sur Attasa Book — uniquement visible par vous.</p>
        <div class="space-y-3">
            @forelse($logs as $log)
            <div class="flex items-start gap-3 py-2 border-b last:border-0" style="border-color:var(--c-border)">
                <div class="w-8 h-8 rounded-full bg-surface flex items-center justify-center text-sm flex-shrink-0">
                    {{ match(explode('_',$log->action)[0] ?? '') {
                        'post'    => '📝',
                        'comment' => '💬',
                        'friend'  => '👥',
                        'login'   => '🔐',
                        'like'    => '❤️',
                        'share'   => '🔁',
                        default   => '🔹'
                    } }}
                </div>
                <div class="flex-1">
                    <p class="text-sm">{{ str_replace('_',' ',ucfirst($log->action)) }}</p>
                    @if($log->ip_address)<p class="text-xs text-muted">{{ $log->ip_address }}</p>@endif
                </div>
                <span class="text-xs text-muted flex-shrink-0">{{ $log->created_at->diffForHumans() }}</span>
            </div>
            @empty
            <p class="text-muted text-center py-8">Aucune activité enregistrée.</p>
            @endforelse
        </div>
        <div class="mt-4">{{ $logs->links() }}</div>
    </div>
</div>
@endsection
