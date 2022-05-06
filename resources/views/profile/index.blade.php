@extends('sections.main')
@section('title')
    {{ $user->firstName . ' ' . $user->lastName }}
@endsection
@section('head')
    <link rel="stylesheet" type="text/css" href="/css/profile.css"/>
@endsection
@section('content')
    <div class="profile">
        <div class="profile__wrapper">
            @include('profile.menu')
            <div
                id="profile-main"
                data-user='@json($user)'
                data-is-current-user="{{ $isCurrentUser ? 'true' : 'false' }}"
            >
            </div>
        </div>
    </div>
@endsection
@section('footer')
    <script src="/js/profile/view.js"></script>
@endsection