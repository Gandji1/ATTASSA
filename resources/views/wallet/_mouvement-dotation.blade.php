{{-- Ce mouvement touche la dotation : on le dit clairement --}}
@if($tx->dotation_amount > 0)
<span class="inline-block text-[11px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 mt-0.5" data-tx-dotation>🎁 {{ $tx->type === 'credit' && \Illuminate\Support\Str::endsWith($tx->reference, '-CR') ? __('Cadeau de dotation') : __('Dotation') }}@if($tx->dotation_amount < $tx->amount) : {{ number_format($tx->dotation_amount, 0, ',', ' ') }} XOF @endif</span>
@endif
