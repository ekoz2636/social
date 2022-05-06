<template>
    <button class="secondary-button" :type="type">
        <slot></slot>
    </button>
</template>

<script>
    export default {
        name: "secondary-button",
        props: {
            type: {
                type: String,
                default: "reset",
            },
        },
    }
</script>

<style lang="scss">
    @import "../../../scss/main.scss";
    .secondary-button {
        background-color: $button_second_blue;
        cursor: pointer;
        border: none;
        -webkit-border-radius: 2px;
        -moz-border-radius: 2px;
        border-radius: 2px;
        width: 80px;
        padding: 5px 0;
        color: $second_font_blue;
    }
</style>