{{-- Affiché à la place des vues dont le fichier source était corrompu dans l'archive d'origine --}}
<div class="max-w-xl mx-auto px-4 py-12">
    <div class="card card-body text-center space-y-3">
        <div class="text-4xl">🛠️</div>
        <h1 class="text-xl font-bold">{{ $title ?? 'Module' }} — vue à restaurer</h1>
        <p class="text-sm text-muted">Le fichier <code>resources/views/{{ $file }}</code> était corrompu (contenu binaire) dans l'archive livrée. Le contrôleur et les données fonctionnent ; seule la vue doit être réécrite ou restaurée depuis une copie saine.</p>
        <a href="{{ route('feed.index') }}" class="btn btn-primary">← Retour au fil</a>
    </div>
</div>
