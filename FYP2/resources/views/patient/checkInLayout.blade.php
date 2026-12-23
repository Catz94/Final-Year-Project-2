<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · Smart Hospital</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font: 1.1rem/1.5 system-ui, sans-serif; color: #182940; background: #f6f8fe; }
        header { background: white; padding: 1rem 5vw; border-bottom: 1px solid #d4deec; color: #174697; font-weight: 750; }
        main { max-width: 44rem; margin: clamp(2rem, 8vh, 6rem) auto; padding: 0 1.25rem; }
        h1 { line-height: 1.15; }
        .option { display: block; width: 100%; text-align: left; text-decoration: none; background: white; border: 1px solid #b9cbe5; border-radius: 1rem; padding: 1.2rem 1.5rem; margin: 1rem 0; font: inherit; font-weight: 650; color: #123d84; cursor: pointer; }
        .option:hover, .option:focus-visible { background: #ebf2ff; outline: 2px solid #285ac3; }
        small { display: block; font-weight: normal; color: #41546b; }
        a { color: #194999; }
    </style>
</head>
<body>
    <header>Smart Hospital · Patient check-in</header>
    <main>
        <h1>@yield('title')</h1>
        @if ($errors->any()) <p role="alert">{{ $errors->first() }}</p> @endif
        @yield('content')
    </main>
</body>
</html>
