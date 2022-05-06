<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <link rel="shortcut icon" href="/images/fav.ico" />
    <title>@yield('title') | VK</title>
    @yield('head')
</head>
<body>
<header class="header">
    <div class="header__wrapper">
        <div id="mobile-menu"></div>
        <div class="header__logo">
            <a href="/">
                <img src="/images/logo.svg" alt="Logo">
            </a>
        </div>
        <div
             id="main-header"
             data-user='@json($currentUser ?? null)'>
        </div>
    </div>
</header>
<div class="content">
    @yield('content')
</div>
<div id="modal"><modal ref="modal"></modal></div>
<footer>
    @yield('footer')
</footer>
</body>
</html>
