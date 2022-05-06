<template>
    <input
            class="form-input"
            :name="name"
            :type="type"
            :title="title"
            :placeholder="placeholder"
            :value="value"
            @input="$emit('input', $event.target.value)"
    />
</template>

<script>
    export default {
        name: "form-input",
        props: {
            name: {
                type: String,
                required: true,
            },
            type: {
                validator: function (value) {
                    return ['text', 'password', 'email', 'hidden', 'number', 'search', 'tel'].indexOf(value) !== -1
                },
                default: 'text',
            },
            title: {
                type: String,
                default: '',
            },
            placeholder: {
                type: String,
                default: '',
            },
            value: {
                type: String,
                default: '',
            },
        },
    }
</script>

<style lang="scss">
    @import "../../../scss/main.scss";
    .form-input {
        background-color: $bg_main_gray;
        height: 30px;
        -webkit-border-radius: 2px;
        -moz-border-radius: 2px;
        border-radius: 2px;
        border: 1px $border_gray solid;
        padding: 0 8px;
        font-size: 14px;
    }

    @media (max-width: $tablet_width) {
        .form-input {
            font-size: 16px;
        }
    }
</style>