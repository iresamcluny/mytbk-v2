<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<title>{{ isset($title) ? $title.' · ' : '' }}MyTBK</title>

@vite(['resources/css/app.css', 'resources/js/app.js'])
{{-- L'écran caisse reste toujours sombre (§ 7.1) : il ne suit pas le réglage d'apparence. --}}
@unless ($toujoursSombre ?? false)
    @fluxAppearance
@endunless
