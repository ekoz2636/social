@extends('sections.main')
@section('title')
    Your messages
@endsection
@section('head')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" type="text/css" href="/css/dialogs.css"/>
@endsection
@section('content')
    @include('sections.messages')
    <div class="dialogs">
        @include('profile.menu')
        <div id="dialogs-list">
            <dialogs-list/>
        </div>
    </div>
@endsection
@section('footer')
    <script src="/js/dialog/list.js"></script>
@endsection