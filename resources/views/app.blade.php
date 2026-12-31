<!DOCTYPE html>
<html lang="km">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <meta name="description" content="{{ $description }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:image" content="{{ $image }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta name="app-version" content="{{ \App\Support\LiveStamp::app() }}">
    <meta name="theme-color" content="#0b0b0c">
    <link rel="icon" type="image/png" href="/images/favicon.png">
    @vite('resources/js/app.js')
</head>
<body>
    <div id="app"></div>
    <noscript>សូមបើក JavaScript ដើម្បីមើលគេហទំព័រនេះ។</noscript>
</body>
</html>
