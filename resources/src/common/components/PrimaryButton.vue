<template>
    <button class="primary-button" :class="{'primary-button_wide': wholeWidth}" :type="type">
        <slot></slot>
    </button>
</template>

<script>
    export default {
        name: "primary-button",
        props: {
            type: {
                type: String,
                default: "submit",
            },
            wholeWidth : {
                type: Boolean,
                default: false,
            },
        },
    }
</script>

<style lang="scss">
    @import "../../../scss/main.scss";
    .primary-button {
        background-color: $button_blue;
        cursor: pointer;
        border: 1px $button_blue solid;
        -webkit-border-radius: 2px;
        -moz-border-radius: 2px;
        border-radius: 2px;
        width: 80px;
        padding: 5px 0;
        color: #FFF;
    }

    .primary-button_wide {
        width: 100%;
    }

    @media (max-width: $tablet_width) {
        .primary-button {
            font-size: 16px;
            width: 160px;
        }
    }
</style>