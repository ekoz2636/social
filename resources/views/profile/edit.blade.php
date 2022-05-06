@extends('sections.main')
@section('title')
    Edit account
@endsection
@section('head')
    <link rel="stylesheet" type="text/css" href="/css/profile.css"/>
@endsection
@section('content')
    @include('sections.messages')
    <div class="profile">
        <div class="profile__wrapper">
            @include('profile.menu')
            <div class="profile-edit">
                <section class="profile-edit__section">
                    <div id="profile-edit-header"></div>
                    <div id="profile-edit">
                        <profile-edit
                                :user='@json($user)'
                        >
                            @csrf
                        </profile-edit>
                    </div>
                </section>
                <aside id="profile-edit-sections-list">
                </aside>
            </div>
        </div>
    </div>
@endsection
@section('footer')
    <script src="/js/profile/edit.js"></script>
@endsection