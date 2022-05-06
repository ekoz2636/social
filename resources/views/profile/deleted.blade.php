@extends('sections.main')
@section('title')
    (Deleted account)
@endsection
@section('head')
    <link rel="stylesheet" type="text/css" href="/css/profile.css"/>
@endsection
@section('content')
    @include('profile.menu')
    <div
        id="profile-deleted"
        data-user='@json($user)'
        data-text='{{ $text }}'
        data-is-current-user='{{ $isCurrentUser ? "true" : "false" }}'
    >
    </div>
@endsection
@section('footer')
    <script src="/js/profile/view.js"></script>
@endsection