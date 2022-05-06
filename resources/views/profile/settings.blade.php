@extends('sections.main')
@section('title')
    Settings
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
                    <div id="profile-settings">
                        <profile-settings
                                :user='@json($user)'
                        >
                            @csrf
                        </profile-settings>
                    </div>
                    <div class="profile-edit__additional">
                        <a href="/profile/delete">Delete profile</a>
                    </div>
                </section>
                <aside id="profile-edit-sections-list">
                </aside>
            </div>
        </div>
    </div>
@endsection
@section('footer')
    <script src="/js/profile/settings.js"></script>
@endsection