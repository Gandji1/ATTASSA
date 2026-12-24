{{-- Choix des centres d'intérêt : pastilles à cocher (champ interests[]), au plus 8 --}}
@php $selected = array_map('strval', (array) ($selected ?? [])); @endphp
<div class="flex flex-wrap gap-2" data-interests-picker>
    @foreach(config('targeting.interests') as $key => [$label])
    <label class="interest-chip">
        <input type="checkbox" name="interests[]" value="{{ $key }}" @checked(in_array($key, $selected, true)) onchange="(function(box){var n=box.closest('[data-interests-picker]').querySelectorAll('input:checked').length;if(n>8){box.checked=false;window.toast&&toast('Au plus 8 centres d\'intérêt.','error')}})(this)">
        <span>{{ __($label) }}</span>
    </label>
    @endforeach
</div>
