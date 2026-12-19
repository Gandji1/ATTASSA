@extends('layouts.app')
@section('title','Préférences de notifications')
@section('content')
<div class="max-w-2xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-6">🔔 Préférences de notifications</h1>
    @include('settings._notifications')
</div>
@endsection
