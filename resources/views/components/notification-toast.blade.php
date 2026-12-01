{{-- Composant : Toasts dynamiques --}}
@once
<div id="toast-container" class="toast-container" aria-live="polite" aria-atomic="false">
    {{-- Les toasts sont injectés par JavaScript --}}
</div>

{{-- Flash Laravel → toast automatique --}}
<script>
document.addEventListener('DOMContentLoaded', () => {
    @if(session('success'))
        window.toast && window.toast(@json(session('success')), 'success');
    @endif
    @if(session('error'))
        window.toast && window.toast(@json(session('error')), 'error');
    @endif
    @if(session('warning'))
        window.toast && window.toast(@json(session('warning')), 'warning');
    @endif
    @if(session('info'))
        window.toast && window.toast(@json(session('info')), 'info');
    @endif
});
</script>
@endonce
