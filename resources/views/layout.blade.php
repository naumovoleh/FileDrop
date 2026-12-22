<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') · FileDrop</title>
    <link rel="icon" href="/mark.svg">
    <link rel="stylesheet" href="/build/bootstrap.min.css">
    <link rel="stylesheet" href="/app.css">
    <script defer src="/build/jquery.min.js"></script>
    <script defer src="/app.js"></script>
</head>
<body>
<header>
    <nav class="wrap d-flex align-items-center" aria-label="Main">
        <a class="brand me-auto" href="/"><img src="/mark.svg" width="32" height="32" alt="">FileDrop</a>
        <a href="/" @if(request()->routeIs('upload')) aria-current="page" @endif>Upload</a>
        <a href="/my-files" @if(request()->routeIs('documents.index')) aria-current="page" @endif>My Files</a>
    </nav>
</header>
<main class="wrap">
    <noscript>Enable JavaScript to upload and manage documents.</noscript>
    @yield('content')
    <aside class="session-note d-flex align-items-start gap-2">
        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3"/></svg>
        <span>Only this browser session can access your files. If you lose the session, you can’t recover them.</span>
    </aside>
</main>
</body>
</html>
