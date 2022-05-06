@extends('sections.main')
@section('title')
    Messages from {{ $partner->firstName . ' ' . $partner->lastName }}
@endsection
@section('head')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" type="text/css" href="/css/dialogs.css"/>
@endsection
@section('content')
    <div class="dialog">
        @include('profile.menu')
        <div class="dialog__wrapper">
            <div
                id="dialog-header"
                data-dialog-id="{{ $dialogId }}"
                data-partner='@json($partner)'
            >
            </div>
            <div
                id="messages-list"
                data-dialog-id="{{ $dialogId }}"
                data-partner-dialog-id="{{ $partnerDialogId }}"
            >
            </div>
            <div class="dialog__send-message-wrapper">
                <div id="send-message" data-dialog-id='{{ $dialogId }}'></div>
            </div>
        </div>
    </div>
@endsection
@section('footer')
    <script src="/js/dialog/index.js"></script>
@endsection