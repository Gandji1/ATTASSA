@php($maDotation = (float) \App\Models\Wallet::where('user_id', auth()->id())->value('dotation_balance'))
@if($maDotation > 0 && \App\Http\Middleware\EnforceSiteSettings::routeEnabled('wallet.dotation'))
<a href="{{ route('wallet.dotation') }}" class="flex items-center gap-3 rounded-2xl bg-amber-100 text-amber-900 px-4 py-3 mb-4 shadow-sm" data-carte-dotation>
    <span class="text-2xl" aria-hidden="true">🎁</span>
    <span class="flex-1 min-w-0"><b class="block">{{ __('Ma dotation') }} : {{ number_format($maDotation, 0, ',', ' ') }} XOF</b><span class="text-xs">{{ __('Offrez des cadeaux avec, dans les lives.') }}</span></span>
    <span aria-hidden="true">›</span>
</a>
@endif
