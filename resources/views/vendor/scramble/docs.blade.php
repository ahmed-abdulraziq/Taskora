{{--
    The API reference at /docs/api (T-106), drawn by Stoplight Elements.
    Taskora's own copy of Scramble's page: the inline scripts carry the
    page's nonce and the pinned files are checked with their hashes, so it
    works under the Content Security Policy (see SecurityHeaders).
--}}
<!doctype html>
<html lang="en" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <meta name="color-scheme" content="light">
    <title>{{ $config->get('ui.title') ?? config('app.name').' API' }}</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">

    <script
        src="https://unpkg.com/@stoplight/elements@8.4.2/web-components.min.js"
        integrity="sha384-JQMvMNVvV8QXHXbrUyttKUojmPo2SI/3ztEsfv2seW/Gdqh8uvfVZSc/8rpCSYP4"
        crossorigin="anonymous"
        nonce="{{ Vite::cspNonce() }}"
    ></script>
    <link
        rel="stylesheet"
        href="https://unpkg.com/@stoplight/elements@8.4.2/styles.min.css"
        integrity="sha384-4SEI8azIKLxyKQW9QIuPrsJaVzrXaKHhlf82/u3KR1Cw5T9lYqsgzg+4MWygH2N2"
        crossorigin="anonymous"
    >

    <style>
        html, body { margin: 0; height: 100%; }
        body { background-color: var(--color-canvas); }
    </style>
</head>
<body style="height: 100vh; overflow-y: hidden">
<elements-api
    id="docs"
    @foreach($config->renderer()->all(except: ['theme']) as $key => $value)
        @continue(! $value)
        {{ $key }}="{{ $value === true ? 'true' : ($value === false ? 'false' : $value) }}"
    @endforeach
/>
<script nonce="{{ Vite::cspNonce() }}">
    document.getElementById('docs').apiDescriptionDocument = @json($result->spec($config->openApiVersion()));
</script>
</body>
</html>
