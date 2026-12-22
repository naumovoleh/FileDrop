<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') · FileDrop</title>
    <link rel="icon" href="/mark.svg">
    <link rel="preload" href="/build/inter.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="/build/bootstrap.min.css">
    <link rel="stylesheet" href="/app.css">
    <script defer src="/build/jquery.min.js"></script>
    <script defer src="/app.js"></script>
</head>
<body>
<header>
    <nav class="wrap d-flex align-items-center" aria-label="Main">
        <a class="brand me-auto" href="/"><img src="/mark.svg" width="38" height="38" alt="">FileDrop</a>
        <a href="/" @if(request()->routeIs('upload')) aria-current="page" @endif>
            <x-icon name="upload"/> Upload
        </a>
        <a href="/my-files" @if(request()->routeIs('documents.index')) aria-current="page" @endif>
            <x-icon name="folder"/> My Files
        </a>
    </nav>
</header>
<main class="wrap">
    <noscript>Enable JavaScript to upload and manage documents.</noscript>
    @yield('content')
    <aside class="session-note text-center">
        <x-icon name="lock"/> Files are private to this browser session.
        <span>When it ends, you lose access.</span>
    </aside>
</main>
</body>
</html>
