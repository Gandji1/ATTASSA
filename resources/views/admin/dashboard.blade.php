@extends('layouts.app')
@section('title','Administration')
@section('content')
<div class="max-w-6xl mx-auto px-4 py-6">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold"><x-icon name="shield" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Tableau de bord Admin') }}</h1>
        <span class="badge">{{ ucfirst(str_replace('-', ' ', auth()->user()->roles->first()?->name ?? 'staff')) }}</span>
    </div>
    @php
        $u = $stats['users']; $q = $stats['queues']; $act = $stats['activity']; $m = $stats['money']; $days = $stats['days'];
        $n = fn ($v) => number_format((float) $v, 0, ',', ' ');
        $tasks = [
            ['🚩', __('Signalements'), $q['reports'], route('admin.moderation.index')],
            ['⚖️', __('Recours'), $q['appeals'], route('admin.appeals.index')],
            ['📣', __('Boosts à valider'), $q['boosts'], route('admin.ads.index')],
        ];
        if ($m !== null) {
            $tasks[] = ['✔️', __('Vérifications'), $q['verifications'], route('admin.verification.index')];
            $tasks[] = ['💸', __('Retraits'), $q['withdrawals'], route('admin.finance.index')];
            $tasks[] = ['👥', __('Gains d\'abonnés à valider'), $q['follower_payouts'], route('admin.finance.index').'#abonnes'];
            $tasks[] = ['🛡️', __('Litiges Marketplace'), $q['disputes'], route('admin.marketplace-orders.index')];
        }
        $chart = function (array $serie, string $color = 'var(--c-primary,#f97316)') {
            $max = max(1, max($serie ?: [1])); $out = '<div class="flex items-end gap-[2px] h-16">';
            foreach ($serie as $d => $v) {
                $out .= '<div class="flex-1 rounded-t" title="'.e(\Illuminate\Support\Carbon::parse($d)->translatedFormat('j M')).' : '.number_format($v, 0, ',', ' ').'" style="background:'.$color.';min-height:2px;height:'.max(3, round($v / $max * 100)).'%;opacity:'.($v ? 1 : .25).'"></div>';
            }
            return $out.'</div>';
        };
    @endphp

    {{-- Période --}}
    <div class="flex items-center justify-between mb-3">
        <h2 class="font-bold text-lg">{{ __('Vue d\'ensemble') }}</h2>
        <div class="flex gap-1 text-sm" data-admin-period>
            @foreach([7, 30, 90] as $p)
            <a href="{{ route('admin.dashboard', ['days' => $p]) }}" class="px-3 py-1 rounded-full border {{ $days === $p ? 'bg-primary text-white' : '' }}" style="border-color:var(--c-border)">{{ $p }} j</a>
            @endforeach
        </div>
    </div>

    {{-- À traiter --}}
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-2 mb-5" data-admin-tasks>
        @foreach($tasks as [$ico, $label, $count, $url])
        <a href="{{ $url }}" class="card px-3 py-2 flex items-center gap-2 hover:shadow-card-hover transition {{ $count ? 'ring-2 ring-primary' : '' }}">
            <span class="text-primary"><x-icon :name="$ico" class="w-6 h-6" /></span>
            <span class="min-w-0"><span class="block text-xl font-black leading-none {{ $count ? 'text-primary' : 'text-muted' }}">{{ $count }}</span><span class="block text-[11px] text-muted truncate">{{ $label }}</span></span>
        </a>
        @endforeach
    </div>

    {{-- Membres --}}
    <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-3 mb-5">
        <div class="card card-body text-center py-3"><p class="text-2xl font-black text-primary">{{ $n($u['total']) }}</p><p class="text-xs text-muted">{{ __('Membres') }}</p><p class="text-[11px] text-green-600">+{{ $n($u['new']) }} sur {{ $days }} j</p></div>
        <div class="card card-body text-center py-3"><p class="text-2xl font-black text-green-600">{{ $n($u['online']) }}</p><p class="text-xs text-muted"><x-icon name="dot" class="inline-block w-3 h-3 align-[-0.1em] text-green-500" /> {{ __('En ligne (5 min)') }}</p></div>
        <div class="card card-body text-center py-3"><p class="text-2xl font-black">{{ $n($u['dau']) }}</p><p class="text-xs text-muted">{{ __('Actifs 24 h') }}</p></div>
        <div class="card card-body text-center py-3"><p class="text-2xl font-black">{{ $n($u['wau']) }}</p><p class="text-xs text-muted">{{ __('Actifs 7 j') }}</p></div>
        <div class="card card-body text-center py-3"><p class="text-2xl font-black">{{ $n($u['mau']) }}</p><p class="text-xs text-muted">{{ __('Actifs 30 j') }}</p></div>
        <div class="card card-body text-center py-3"><p class="text-2xl font-black">{{ $u['mau'] > 0 ? round($u['dau'] / $u['mau'] * 100) : 0 }} %</p><p class="text-xs text-muted">{{ __('Fidélité (24 h / 30 j)') }}</p></div>
    </div>

    {{-- Courbes --}}
    <div class="grid grid-cols-1 md:grid-cols-{{ $m !== null ? 4 : 3 }} gap-3 mb-5">
        <div class="card card-body py-3"><div class="flex justify-between text-sm mb-2"><b>{{ __('Inscriptions') }}</b><span class="text-muted">{{ $n(array_sum($stats['series']['users'])) }}</span></div>{!! $chart($stats['series']['users']) !!}</div>
        <div class="card card-body py-3"><div class="flex justify-between text-sm mb-2"><b>{{ __('Publications') }}</b><span class="text-muted">{{ $n(array_sum($stats['series']['posts'])) }}</span></div>{!! $chart($stats['series']['posts'], '#2563eb') !!}</div>
        <div class="card card-body py-3"><div class="flex justify-between text-sm mb-2"><b>{{ __('Interactions') }}</b><span class="text-muted">{{ $n(array_sum($stats['series']['engagement'])) }}</span></div>{!! $chart($stats['series']['engagement'], '#16a34a') !!}</div>
        @if($m !== null)
        <div class="card card-body py-3"><div class="flex justify-between text-sm mb-2"><b>{{ __('Commissions (XOF)') }}</b><span class="text-muted">{{ $n($m['commission']) }}</span></div>{!! $chart($stats['series']['revenue'], '#9333ea') !!}</div>
        @endif
    </div>

    {{-- Activité sur la période --}}
    <div class="card card-body mb-5">
        <h3 class="font-bold mb-3">{{ __('Activité sur') }} {{ $days }} {{ __('jours') }}</h3>
        <div class="grid grid-cols-3 sm:grid-cols-4 md:grid-cols-6 gap-2 text-center">
            @foreach([['📝','Publications','posts'],['💬','Commentaires','comments'],['👍','Réactions','reactions'],['✉️','Messages','messages'],['📸','Stories','stories'],['🔴','Lives','lives'],['🛒','Annonces','listings'],['💼','Emplois','jobs'],['📅','Événements','events'],['👪','Groupes','groups'],['📄','Pages','pages'],['🎮','Parties de jeu','games']] as [$ico,$label,$key])
            <div class="border rounded-lg py-2" style="border-color:var(--c-border)"><div class="flex justify-center text-muted"><x-icon :name="$ico" class="w-5 h-5" /></div><div class="font-bold">{{ $n($act[$key]) }}</div><div class="text-[10px] text-muted">{{ $label }}</div></div>
            @endforeach
        </div>
    </div>

    {{-- Argent (super-admin / admin) --}}
    @if($m !== null)
    <div class="card card-body mb-5" data-admin-money>
        <div class="flex items-center justify-between mb-3"><h3 class="font-bold"><x-icon name="wallet" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Argent') }}</h3><a href="{{ route('admin.finance.index') }}" class="text-accent text-sm hover:underline">{{ __('Détail finances') }}</a></div>
        <div class="grid grid-cols-2 md:grid-cols-5 gap-3 text-center mb-3">
            <div><p class="text-xl font-black text-green-600">{{ $n($m['commission']) }}</p><p class="text-[11px] text-muted">{{ __('Commissions Attasa (') }}{{ $days }} j)</p></div>
            <div><p class="text-xl font-black">{{ $n($m['volume']) }}</p><p class="text-[11px] text-muted">{{ __('Volume échangé') }}</p></div>
            <div><p class="text-xl font-black">{{ $n($m['wallets']) }}</p><p class="text-[11px] text-muted">{{ __('Dans les portefeuilles') }}</p></div>
            <div><p class="text-xl font-black">{{ $n($m['escrow']) }}</p><p class="text-[11px] text-muted">{{ __('En séquestre') }}</p></div>
            <div><p class="text-xl font-black text-primary">{{ $n($m['withdrawals_pending']) }}</p><p class="text-[11px] text-muted">{{ __('Retraits à payer') }}</p></div>
        </div>
        @if($m['by_source']->isNotEmpty())
        <div class="text-sm space-y-1">
            @foreach($m['by_source'] as $src)
            <div class="flex justify-between border-b py-1" style="border-color:var(--c-border)"><span>{{ \App\Models\PlatformRevenue::SOURCES[$src->source] ?? $src->source }} <span class="text-muted text-xs">· {{ $src->n }} opération(s)</span></span><b>{{ $n($src->commission) }} XOF</b></div>
            @endforeach
        </div>
        @else
        <p class="text-sm text-muted">{{ __('Aucune commission sur la période.') }}</p>
        @endif
    </div>
    @endif

    {{-- Publications les plus vues --}}
    <div class="card card-body mb-8">
        <h3 class="font-bold mb-3"><x-icon name="flame" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Publications les plus vues (') }}{{ $days }} j)</h3>
        @forelse($stats['topPosts'] as $t)
        <a href="{{ route('posts.show', $t['post']) }}" class="flex items-center gap-3 py-2 border-b hover:bg-hover rounded" style="border-color:var(--c-border)">
            <img src="{{ $t['post']->user->avatar_url }}" class="avatar avatar-sm" alt="">
            <div class="min-w-0 flex-1"><p class="text-sm font-semibold truncate">{{ $t['post']->user->full_name }}</p><p class="text-xs text-muted truncate">{{ \Illuminate\Support\Str::limit($t['post']->content ?: ucfirst($t['post']->type), 90) }}</p></div>
            <div class="text-right text-xs"><b>{{ $n($t['reach']) }}</b> {{ __('pers.') }}<br><span class="text-muted">{{ $n($t['impressions']) }} {{ __('aff.') }}</span></div>
        </a>
        @empty
        <p class="text-sm text-muted">{{ __('Les affichages sont comptés depuis la mise en service des statistiques : les premières publications apparaîtront ici.') }}</p>
        @endforelse
    </div>

    {{-- Navigation admin --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-8">
        <a href="{{ route('admin.users.index') }}" class="card text-center p-4 hover:shadow-card-hover transition"><x-icon name="users" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> <p class="mt-2 font-semibold">{{ __('Utilisateurs') }}</p></a>
        <a href="{{ route('admin.moderation.index') }}" class="card text-center p-4 hover:shadow-card-hover transition"><x-icon name="flag" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> <p class="mt-2 font-semibold">{{ __('Modération') }}</p>@if($q['reports'])<span class="badge mt-1">{{ $q['reports'] }}</span>@endif</a>
        @role('super-admin|admin')
        <a href="{{ route('admin.verification.index') }}" class="card text-center p-4 hover:shadow-card-hover transition"><x-icon name="check-circle" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> <p class="mt-2 font-semibold">{{ __('Vérifications') }}</p>@if($q['verifications'])<span class="badge mt-1">{{ $q['verifications'] }}</span>@endif</a>
        @endrole
        <a href="{{ route('admin.appeals.index') }}" class="card text-center p-4 hover:shadow-card-hover transition"><x-icon name="scale" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> <p class="mt-2 font-semibold">{{ __('Recours') }}</p>@if($q['appeals'])<span class="badge mt-1">{{ $q['appeals'] }}</span>@endif</a>
        <a href="{{ route('admin.ads.index') }}" class="card text-center p-4 hover:shadow-card-hover transition"><x-icon name="megaphone" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> <p class="mt-2 font-semibold">{{ __('Publicités') }}</p></a>
        <a href="{{ route('admin.pages.index') }}" class="card text-center p-4 hover:shadow-card-hover transition"><x-icon name="file" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> <p class="mt-2 font-semibold">{{ __('Pages') }}</p></a>
        <a href="{{ route('admin.groups.index') }}" class="card text-center p-4 hover:shadow-card-hover transition"><x-icon name="users" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> <p class="mt-2 font-semibold">{{ __('Groupes') }}</p></a>
        <a href="{{ route('admin.announcements.index') }}" class="card text-center p-4 hover:shadow-card-hover transition"><x-icon name="megaphone" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> <p class="mt-2 font-semibold">{{ __('Annonces') }}</p></a>
        @role('super-admin|admin')
        <a href="{{ route('admin.marketplace-orders.index') }}" class="card text-center p-4 hover:shadow-card-hover transition"><x-icon name="shield" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> <p class="mt-2 font-semibold">{{ __('Ventes sécurisées') }}</p></a>
        <a href="{{ route('admin.finance.index') }}" class="card text-center p-4 hover:shadow-card-hover transition"><x-icon name="wallet" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> <p class="mt-2 font-semibold">{{ __('Finances') }}</p></a>
        <a href="{{ route('admin.comptabilite.index') }}" class="card text-center p-4 hover:shadow-card-hover transition"><x-icon name="receipt" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> <p class="mt-2 font-semibold">{{ __('Comptabilité') }}</p></a>
        <a href="{{ route('admin.sound-library.index') }}" class="card text-center p-4 hover:shadow-card-hover transition"><x-icon name="music" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> <p class="mt-2 font-semibold">{{ __('Bibliothèque de sons') }}</p></a>
        <a href="{{ route('admin.dotation.index') }}" class="card text-center p-4 hover:shadow-card-hover transition">🎁 <p class="mt-2 font-semibold">{{ __('Dotation de bienvenue') }}</p></a>
        <a href="{{ route('admin.stickers.index') }}" class="card text-center p-4 hover:shadow-card-hover transition"><x-icon name="smile" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> <p class="mt-2 font-semibold">{{ __('Stickers et GIF') }}</p></a>
        <a href="{{ route('admin.payment-providers.index') }}" class="card text-center p-4 hover:shadow-card-hover transition"><x-icon name="link" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> <p class="mt-2 font-semibold">{{ __('Passerelles de paiement') }}</p></a>
        <a href="{{ route('admin.audit.index') }}" class="card text-center p-4 hover:shadow-card-hover transition"><x-icon name="receipt" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> <p class="mt-2 font-semibold">{{ __('Journal d\'audit') }}</p></a>
        <a href="{{ route('admin.settings.index') }}" class="card text-center p-4 hover:shadow-card-hover transition"><x-icon name="settings" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> <p class="mt-2 font-semibold">{{ __('Paramètres') }}</p></a>
        @endrole
    </div>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        {{-- Derniers utilisateurs --}}
        <div class="card card-body">
            <div class="flex items-center justify-between mb-4">
                <h3 class="font-bold">{{ __('Derniers inscrits') }}</h3>
                <a href="{{ route('admin.users.index') }}" class="text-accent text-sm hover:underline">{{ __('Voir tout') }}</a>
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
                <h3 class="font-bold">{{ __('Signalements récents') }}</h3>
                <a href="{{ route('admin.moderation.index') }}" class="text-accent text-sm hover:underline">{{ __('Voir tout') }}</a>
            </div>
            <div class="space-y-3">
                @forelse($recent_reports as $report)
                <div class="flex items-center gap-3">
                    <img src="{{ $report->reporter->avatar_url }}" class="avatar avatar-sm">
                    <div class="flex-1 min-w-0">
                        <p class="text-sm">{{ $report->reporter->first_name }} a signalé <strong>{{ class_basename($report->reportable_type) }}</strong></p>
                        <p class="text-xs text-muted">{{ $report->reason }}</p>
                    </div>
                    <a href="{{ route('admin.moderation.index') }}" class="text-xs text-accent">{{ __('Voir') }}</a>
                </div>
                @empty
                <p class="text-muted text-sm text-center py-3">{{ __('Aucun signalement') }}</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
