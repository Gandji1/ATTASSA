@extends(auth()->check() ? 'layouts.app' : 'layouts.guest')
@section('title', 'E-mails désactivés')
@section('content')
<div class="max-w-lg mx-auto px-4 py-10">
    <div class="card card-body text-center space-y-3" data-unsubscribed>
        <div class="text-4xl"><x-icon name="check-circle" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </div>
        <h1 class="text-xl font-bold">{{ __('C\'est noté') }}</h1>
        <p class="text-sm text-muted">{{ __('Vous ne recevrez plus ce type d\'e-mail. Vous pouvez changer d\'avis à tout moment dans Paramètres → Notifications.') }}</p>
        <a href="{{ url('/settings') }}" class="btn btn-primary mx-auto">{{ __('Gérer mes notifications') }}</a>
    </div>
</div>
@endsection
