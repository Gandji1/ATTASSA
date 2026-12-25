@auth
@php
    $__annonces = \Illuminate\Support\Facades\Cache::remember('announcements.active', 60, fn () => \App\Models\SystemAnnouncement::active()->where('pin_in_feed', false)->latest()->limit(5)->get(['id', 'title', 'content', 'type'])->all());
    if ($__annonces) {
        $__masquees = \App\Models\AnnouncementDismissal::where('user_id', auth()->id())->whereIn('announcement_id', collect($__annonces)->pluck('id'))->pluck('announcement_id')->all();
        $__annonces = array_values(array_filter($__annonces, fn ($a) => !in_array($a->id, $__masquees, true)));
    }
    $__cls = ['info' => 'alert-info', 'success' => 'alert-success', 'warning' => 'alert-warning', 'danger' => 'alert-error'];
@endphp
@foreach($__annonces as $a)
<div class="alert {{ $__cls[$a->type] ?? 'alert-info' }} m-4 flex items-start gap-3" data-announcement="{{ $a->id }}" x-data="{open:true}" x-show="open">
    <span><x-icon name="megaphone" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span>
    <div class="flex-1"><strong>{{ $a->title }}</strong><div class="text-sm whitespace-pre-line">{{ $a->content }}</div></div>
    @if($a->type !== 'danger')
    <button type="button" class="text-lg leading-none" aria-label="{{ __('Masquer') }}" x-on:click="open=false; window.act('{{ route('announcements.dismiss', $a->id) }}','POST',null,{silent:true})">&times;</button>
    @endif
</div>
@endforeach
@endauth
