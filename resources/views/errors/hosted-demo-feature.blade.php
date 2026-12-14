@extends('layouts.guest')

@section('title', 'Unavailable in hosted demo')

@section('content')
<main class="container py-5" role="main" style="padding:3rem 1.25rem;max-width:52rem;margin:auto">
    <section class="card mx-auto p-4" style="max-width: 42rem;padding:2rem;border-radius:1rem" aria-labelledby="demo-feature-title">
        <h1 id="demo-feature-title" class="h3">{{ $feature }} is unavailable</h1>
        <p>This hosted demonstration does not have the required delivery or persistent storage service configured. Nothing was submitted or reported as completed.</p>
        <a class="btn btn-primary" href="{{ url('/') }}">Return to the home page</a>
    </section>
</main>
@endsection
