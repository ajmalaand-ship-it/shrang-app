<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Featuring permission — Shrang</title>
    <link rel="stylesheet" href="{{ asset('css/shrang.css') }}">
</head>
<body>
<main class="sh-page-wrap sh-page-wrap--narrow">
    <h1 class="sh-heading">Featuring permission</h1>
    <p>{{ $title }}</p>
    @if($saved)
        <p>{{ $choice === 'keep' ? 'Thank you. Your permission was saved.' : 'Your song is now private and featuring permission was withdrawn.' }}</p>
    @else
        <p>{{ $choice === 'keep' ? 'Allow Shrang to feature this song?' : 'Make this song private and stop featuring it?' }}</p>
        <form method="POST" action="{{ request()->fullUrl() }}">
            @csrf
            <button class="sh-btn sh-btn--primary" type="submit">{{ $choice === 'keep' ? 'Keep featuring' : 'Stop featuring' }}</button>
        </form>
    @endif
</main>
@include('components.footer')
</body>
</html>
