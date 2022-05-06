@extends('sections.main')
@section('title', 'Sign in')
@section('head')
    <link rel="stylesheet" type="text/css" href="/css/auth.css"/>
@endsection
@section('content')
    @include('sections.messages')
    <div id="auth-form" class="auth">
        <auth-form>
            @csrf
        </auth-form>
    </div>
@endsection
@section('footer')
    <script src="/js/auth/index.js"></script>
@endsection