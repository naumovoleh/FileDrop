<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') · FileDrop</title>
    <link rel="stylesheet" href="/build/bootstrap.min.css">
    <script defer src="/build/jquery.min.js"></script>
    <script defer src="/app.js"></script>
</head>
<body class="container py-4">
<nav class="d-flex gap-4 mb-5">
    <strong>FileDrop</strong>
    <a href="/">Upload</a>
    <a href="/my-files">My Files</a>
</nav>
<main>
    <h1>@yield('title')</h1>
    <p id="feedback" role="status"></p>
    @yield('content')
</main>
</body>
</html>
