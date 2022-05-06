<?php /** @var Illuminate\Support\ViewErrorBag $errors */ ?>
<div
    id="messages"
    data-external-info="{{ session('info', '') }}"
    data-external-notice="{{ session('notice', '') }}"
    data-external-errors='@json($errors->getBag("default")->getMessages(), JSON_FORCE_OBJECT)'
>
</div>