{{--
| One clean page for every HTTP error. Self-contained (inline styles, no
| database, no session, no compiled assets) so it still shows when the
| error comes from the database or a missing build.
--}}
@php
    $code = (int) ($code ?? 500);
    $key = in_array($code, [401, 403, 404, 405, 419, 500, 503], true) ? $code : ($code >= 500 ? 500 : 404);
    $app = config('app.name', 'MyBudgetWay');
    $home = url('/');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#F4EFE6">
    <title>{{ $code }} · {{ __('errors.pages.'.$key.'.title') }} · {{ $app }}</title>
    <link rel="icon" href="/favicon.ico">
    <style>
        *{box-sizing:border-box}html,body{margin:0;height:100%}
        body{font-family:"IBM Plex Sans",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#F4EFE6;color:#221E19;display:flex;align-items:center;justify-content:center;padding:24px}
        main{width:100%;max-width:440px;text-align:left}
        .brand{display:inline-flex;align-items:center;gap:10px;color:#221E19;text-decoration:none;font-weight:600;margin-bottom:48px;font-family:Georgia,"Iowan Old Style",serif;font-size:18px}
        .brand img{width:28px;height:28px}
        .code{font-family:Georgia,"Iowan Old Style",serif;font-size:96px;line-height:1;font-weight:600;letter-spacing:-3px;color:#1F5A44;margin:0}
        h1{font-family:Georgia,"Iowan Old Style",serif;font-size:26px;font-weight:600;margin:20px 0 8px;letter-spacing:-.3px}
        p{color:#6E6457;margin:0 0 32px;line-height:1.6}
        .actions{display:flex;gap:10px;flex-wrap:wrap}
        a.btn{display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:0 18px;border-radius:8px;text-decoration:none;font-weight:600;font-size:15px}
        .primary{background:#1F5A44;color:#FBF8F2}.secondary{background:transparent;color:#221E19;border:1px solid #CFC2AE}
        a.btn:hover{filter:brightness(1.08)}
        @media (prefers-color-scheme: dark){body{background:#171512;color:#F1EBE1}.brand{color:#F1EBE1}p{color:#A59C8E}.secondary{color:#F1EBE1;border-color:#4A4339}.code{color:#8FCBA7}.primary{background:#8FCBA7;color:#12211A}}
    </style>
</head>
<body>
<main data-testid="error-{{ $code }}">
    <a class="brand" href="{{ $home }}"><img src="/icons/icon.svg" alt=""> {{ $app }}</a>
    <p class="code">{{ $code }}</p>
    <h1>{{ __('errors.pages.'.$key.'.title') }}</h1>
    <p>{{ __('errors.pages.'.$key.'.text') }}</p>
    <div class="actions">
        <a class="btn primary" href="{{ $home }}">{{ __('errors.home') }}</a>
        @if ($key === 419)
            <a class="btn secondary" href="javascript:location.reload()">{{ __('errors.reload') }}</a>
        @else
            <a class="btn secondary" href="javascript:history.back()">{{ __('errors.back') }}</a>
        @endif
    </div>
</main>
</body>
</html>
