@extends(auth()->check() ? 'layouts.app' : 'layouts.guest')
@section('title', "Politique de confidentialité")
@section('content')
<div class="max-w-3xl mx-auto px-4 py-8">
    <h1 class="text-3xl font-bold mb-4">Politique de confidentialité</h1>
    <div class="card card-body text-sm text-muted leading-relaxed">
        <p>Texte juridique à fournir par Attasa Book. Cette page a été ajoutée car la route existait sans vue associée.</p>
    </div>
</div>
@endsection
