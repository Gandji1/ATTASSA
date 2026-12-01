@extends(auth()->check() ? 'layouts.app' : 'layouts.guest')
@section('title', "Conditions d'utilisation")
@section('content')
<div class="max-w-3xl mx-auto px-4 py-8">
    <h1 class="text-3xl font-bold mb-4">Conditions d'utilisation</h1>
    <div class="card card-body text-sm text-muted leading-relaxed">
        <p>Texte juridique à fournir par Attasa Book. Cette page a été ajoutée car la route existait sans vue associée.</p>
    </div>
</div>
@endsection
