@extends('layouts.app')
@section('title', $page->name.' — Statistiques')
@section('content')
<div class="max-w-4xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-6">📊 Statistiques — {{ $page->name }}</h1>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="card text-center"><p class="text-3xl font-bold text-primary">{{ number_format($stats['followers']) }}</p><p class="text-xs text-muted">Abonnés</p></div>
        <div class="card text-center"><p class="text-3xl font-bold">{{ number_format($stats['posts']) }}</p><p class="text-xs text-muted">Publications</p></div>
        <div class="card text-center"><p class="text-3xl font-bold text-accent">{{ number_format($stats['reach']) }}</p><p class="text-xs text-muted">Portée totale</p></div>
        <div class="card text-center"><p class="text-3xl font-bold" style="color:#f59e0b">{{ number_format($stats['engagement']) }}</p><p class="text-xs text-muted">Engagements</p></div>
    </div>
    <div class="card">
        <h3 class="font-bold mb-4">Publications récentes</h3>
        <table class="w-full text-sm">
            <thead><tr class="text-left text-muted border-b" style="border-color:var(--c-border)">
                <th class="pb-2">Publication</th><th class="pb-2">Vues</th><th class="pb-2">Réactions</th><th class="pb-2">Commentaires</th>
            </tr></thead>
            <tbody>
                @foreach($recentPosts as $post)
                <tr class="border-b py-2" style="border-color:var(--c-border)">
                    <td class="py-2 pr-4 max-w-xs truncate">{{ $post->content ?? '(Média)' }}</td>
                    <td class="py-2">{{ number_format($post->views_count) }}</td>
                    <td class="py-2">{{ number_format($post->reactions_count) }}</td>
                    <td class="py-2">{{ number_format($post->all_comments_count) }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
