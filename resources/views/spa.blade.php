<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $estabelecimento->nome }}</title>
    <meta name="description" content="Veja os serviços e agende seu horário no {{ $estabelecimento->nome }}.">
    <meta property="og:title" content="{{ $estabelecimento->nome }}">
    <meta property="og:description" content="Veja os serviços e agende seu horário online.">
    @if ($estabelecimento->imagem_url)
        <meta property="og:image" content="{{ $estabelecimento->imagem_url }}">
    @endif
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.jsx'])
    <link rel="manifest" href="/manifest.webmanifest">
    {{-- Iguais ao --color-fundo do app.css, claro e escuro --}}
    <meta name="theme-color" content="#ffffff" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#0f0f10" media="(prefers-color-scheme: dark)">
    <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
    <meta name="apple-mobile-web-app-title" content="{{ $estabelecimento->nome }}">
</head>
<body>
    <div id="app"></div>
</body>
</html>
