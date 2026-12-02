<!DOCTYPE html>
<html lang="{{ $locale }}" data-bs-theme="light">
<head>
    <title>{{ $title }}</title>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="{{ $stylesheetUrl }}" rel="stylesheet">
</head>
<body>

<main class="container py-4">
    <div class="card w-100">
        <div class="card-header">
            <h1 class="h4 mb-0">{{ $title }}</h1>
        </div>
        <div class="card-body">{!! $content !!}</div>
    </div>
</main>

</body>
</html>
