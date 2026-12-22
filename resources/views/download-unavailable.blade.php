@extends('layout')
@section('title', 'Download unavailable')
@section('content')
    <section class="empty text-center">
        <h1>Download unavailable</h1>
        <p>We couldn’t read this file. Try again later from My Files.</p>
        <a class="btn btn-primary" href="/my-files">Back to My Files</a>
    </section>
@endsection
