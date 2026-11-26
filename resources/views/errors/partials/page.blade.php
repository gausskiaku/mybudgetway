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
    <meta name="theme-color" content="#0B0D0F">
    <title>{{ $code }} · {{ __('errors.pages.'.$key.'.title') }} · {{ $app }}</title>
    <link rel="icon" href="/favicon.ico">
    <style>
        *{box-sizing:border-box}html,body{margin:0;height:100%}
        body{font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#0B0D0F;color:#E8EAED;display:flex;align-items:center;justify-content:center;padding:24px}
        main{width:100%;max-width:420px;text-align:center}
        .brand{display:inline-flex;align-items:center;gap:8px;color:#E8EAED;text-decoration:none;font-weight:600;margin-bottom:40px}
        .brand img{width:28px;height:28px}
        .code{font-size:72px;line-height:1;font-weight:700;letter-spacing:-2px;color:#3DDC97;margin:0}
        h1{font-size:22px;margin:16px 0 8px}
        p{color:#9AA0A6;margin:0 0 32px;line-height:1.5}
        .actions{display:flex;gap:12px;justify-content:center;flex-wrap:wrap}
        a.btn{display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:0 20px;border-radius:12px;text-decoration:none;font-weight:500;font-size:15px}
        .primary{background:#3DDC97;color:#0B0D0F}.secondary{background:#1C2024;color:#E8EAED}
        a.btn:hover{filter:brightness(1.1)}
        @media (prefers-color-scheme: light){body{background:#F7F8FA;color:#111418}.brand{color:#111418}p{color:#5F6368}.secondary{background:#E8EAED;color:#111418}.code{color:#1A9E66}.primary{background:#1A9E66;color:#fff}}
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
