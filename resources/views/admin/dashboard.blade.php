@extends('layouts.app')
@section('title','Administration')
@section('content')
<div class="max-w-6xl mx-auto px-4 py-6">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold">🛡️ Tableau de bord Admin</h1>
        <span class="badge">{{ ucfirst(str_replace('-', ' ', auth()->user()->roles->first()?->name ?? 'staff')) }}</span>
    </div>
    {{-- Stats --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-8">
        <div class="card card-body text-center"><p class="text-3xl font-bold text-primary">{{ number_format($stats['users_total']) }}</p><p class="text-sm text-muted">Utilisateurs</p><p class="text-xs text-green-600">+{{ $stats['users_today'] }} aujourd'hui</p></div>
        <div class="card card-body text-center"><p class="text-3xl font-bold">{{ number_format($stats['posts_total']) }}</p><p class="text-sm text-muted">Publications</p><p class="text-xs text-muted">+{{ $stats['posts_today'] }} aujourd'hui</p></div>
        <div class="card card-body text-center"><p class="text-3xl font-bold text-red-500">{{ $stats['reports_pending'] }}</p><p class="text-sm text-muted">Signalements</p><p class="text-xs text-muted">en attente</p></div>
        <div class="card card-body text-center"><p class="text-3xl font-bold text-green-600">{{ $stats['revenue_month'] === null ? '—' : number_format($stats['revenue_month'],0,',',' ') }}</p><p class="text-sm text-muted">Revenus (XOF)</p><p class="text-xs text-muted">ce mois</p></div>
    </div>
    {{-- Navigation admin --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-8">
        <a href="{{ route('admin.users.index') }}" class="card text-center p-4 hover:shadow-card-hover transition">👥<p class="mt-2 font-semibold">Utilisateurs</p></a>
        <a href="{{ route('admin.moderation.index') }}" class="card text-center p-4 hover:shadow-card-hover transition">🚩<p class="mt-2 font-semibold">Modération</p>@if($stats['reports_pending'])<span class="badge mt-1">{{ $stats['reports_pending'] }}</span>@endif</a>
        @role('super-admin|admin')
        <a href="{{ route('admin.verification.index') }}" class="card text-center p-4 hover:shadow-card-hover transition">✔️<p class="mt-2 font-semibold">Vérifications</p>@if($stats['verifications_pending'])<span class="badge mt-1">{{ $stats['verifications_pending'] }}</span>@endif</a>
        @endrole
        <a href="{{ route('admin.appeals.index') }}" class="card text-center p-4 hover:shadow-card-hover transition">⚖️<p class="mt-2 font-semibold">Recours</p>@if($stats['appeals_pending'])<span class="badge mt-1">{{ $stats['appeals_pending'] }}</span>@endif</a>
        <a href="{{ route('admin.ads.index') }}" class="card text-center p-4 hover:shadow-card-hover transition">📣<p class="mt-2 font-semibold">Publicités</p></a>
        <a href="{{ route('admin.pages.index') }}" class="card text-center p-4 hover:shadow-card-hover transition">📄<p class="mt-2 font-semibold">Pages</p></a>
        <a href="{{ route('admin.groups.index') }}" class="card text-center p-4 hover:shadow-card-hover transition">👪<p class="mt-2 font-semibold">Groupes</p></a>
        <a href="{{ route('admin.announcements.index') }}" class="card text-center p-4 hover:shadow-card-hover transition">📢<p class="mt-2 font-semibold">Annonces</p></a>
        @role('super-admin|admin')
        <a href="{{ route('admin.marketplace-orders.index') }}" class="card text-center p-4 hover:shadow-card-hover transition">🛡️<p class="mt-2 font-semibold">Ventes sécurisées</p></a>
        <a href="{{ route('admin.finance.index') }}" class="card text-center p-4 hover:shadow-card-hover transition">💰<p class="mt-2 font-semibold">Finances</p></a>
        <a href="{{ route('admin.audit.index') }}" class="card text-center p-4 hover:shadow-card-hover transition">🧾<p class="mt-2 font-semibold">Journal d'audit</p></a>
        <a href="{{ route('admin.settings.index') }}" class="card text-center p-4 hover:shadow-card-hover transition">⚙️<p class="mt-2 font-semibold">Paramètres</p></a>
        @endrole
    </div>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        {{-- Derniers utilisateurs --}}
        <div class="card card-body">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-bold">Derniers inscrits</h3>
                <a href="{{ route('admin.users.index') }}" class="text-accent text-sm hover:underline">Voir tout</a>
            </div>
            <div class="space-y-3">
                @foreach($recent_users as $user)
                <div class="flex items-center gap-3">
                    <img src="{{ $user->avatar_url }}" class="avatar avatar-sm">
                    <div class="flex-1 min-w-0">
                        <p class="font-semibold text-sm truncate">{{ $user->full_name }}</p>
                        <p class="text-xs text-muted">{{ $user->email }}</p>
                    </div>
                    <span class="text-xs text-muted">{{ $user->created_at->diffForHumans() }}</span>
                </div>
                @endforeach
            </div>
        </div>
        {{-- Derniers signalements --}}
        <div class="card card-body">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-bold">Signalements récents</h3>
                <a href="{{ route('admin.moderation.index') }}" class="text-accent text-sm hover:underline">Voir tout</a>
            </div>
            <div class="space-y-3">
                @forelse($recent_reports as $report)
                <div class="flex items-center gap-3">
                    <img src="{{ $report->reporter->avatar_url }}" class="avatar avatar-sm">
                    <div class="flex-1 min-w-0">
                        <p class="text-sm">{{ $report->reporter->first_name }} a signalé <strong>{{ class_basename($report->reportable_type) }}</strong></p>
                        <p class="text-xs text-muted">{{ $report->reason }}</p>
                    </div>
                    <a href="{{ route('admin.moderation.index') }}" class="text-xs text-accent">Voir</a>
                </div>
                @empty
                <p class="text-muted text-sm text-center py-3">Aucun signalement</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
