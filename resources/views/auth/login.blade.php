<!doctype html>
@php $dir = in_array(app()->getLocale(), config('locales.rtl')) ? 'rtl' : 'ltr'; @endphp
<html lang="{{ app()->getLocale() }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('כניסה ל-:app', ['app' => config('app.name', 'EasyCRM')]) }}</title>
    <link rel="icon" href="{{ asset('assets/img/easycrm-mark.svg') }}" type="image/svg+xml">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/css/bootstrap{{ $dir === 'rtl' ? '.rtl' : '' }}.min.css" rel="stylesheet" crossorigin="anonymous">
    <style>
        body {
            min-height: 100vh;
            background: linear-gradient(135deg, #0f172a, #1d4ed8);
            text-align: start;
        }
        .login-card {
            width: min(420px, 92vw);
            border: 0;
            box-shadow: 0 25px 60px rgba(15, 23, 42, 0.35);
        }
        .login-logo {
            display: block;
            width: min(420px, 100%);
            height: auto;
            margin: 0 auto 1.25rem;
        }
        .login-lang-switch {
            text-align: center;
            margin-bottom: 1rem;
        }
        .login-lang-switch a {
            color: rgba(255, 255, 255, 0.85);
            text-decoration: none;
            font-size: 0.875rem;
        }
        .login-lang-switch a.active {
            color: #fff;
            font-weight: 600;
            text-decoration: underline;
        }
        .login-lang-switch span {
            color: rgba(255, 255, 255, 0.5);
            margin: 0 0.4rem;
        }
    </style>
    @include('partials.global-css')
</head>
@php
    $appName = config('app.name', 'EasyCRM');
    $appLogo = asset('assets/img/easycrm-logo.svg');
@endphp
<body class="d-flex align-items-center justify-content-center">
    <div>
        <div class="login-lang-switch">
            @foreach (config('locales.available') as $localeCode => $localeLabel)
                @if (!$loop->first)
                    <span>|</span>
                @endif
                <a class="{{ app()->getLocale() === $localeCode ? 'active' : '' }}" href="{{ route('locale.switch', $localeCode) }}">{{ $localeLabel }}</a>
            @endforeach
        </div>
        <div class="card login-card">
            <div class="card-body p-4 p-md-5">
                <img class="login-logo" src="{{ $appLogo }}" alt="{{ $appName }}">
                <div class="mb-4">
                    <h1 class="h3 mb-1">{{ __('התחברות') }}</h1>
                    <p class="text-muted mb-0">{{ __('הזן את פרטי הגישה שלך כדי להמשיך.') }}</p>
                </div>

                @include('partials.alerts')

                <form method="POST" action="{{ route('login.submit') }}" class="d-grid gap-3">
                    @csrf
                    <div>
                        <label class="form-label" for="email">{{ __('דוא"ל') }}</label>
                        <input class="form-control" id="email" name="email" type="email" value="{{ old('email') }}" required autofocus>
                    </div>
                    <div>
                        <label class="form-label" for="password">{{ __('סיסמה') }}</label>
                        <input class="form-control" id="password" name="password" type="password" required>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" id="remember" name="remember" type="checkbox" value="1">
                        <label class="form-check-label" for="remember">{{ __('זכור אותי') }}</label>
                    </div>
                    <button class="btn btn-primary" type="submit">{{ __('כניסה') }}</button>
                </form>
            </div>
        </div>
    </div>
</body>
</html>
