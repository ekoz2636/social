<template>
    <div class="button">
        <a class="button__wrapper" :href="link">
            <span class="button__label">{{ text }}</span>
        </a>
    </div>
</template>

<script>
    export default {
        name: "link-button",
        props: {
            link: {
                type: String,
                default: "",
            },
            text: {
                type: String,
                default: "",
            },
        },
    }
</script>

<style lang="scss">
    @import "../../../scss/main.scss";
    .button {
        text-align: center;
    }

    .button__wrapper {
        display: inline-block;
        width: 100%;
        padding: 5px 0;
        background-color: $bg_blue_light;

        &:hover {
            background-color: #e1e5eb;
        }
    }

    @media (max-width: $tablet_width) {
        .button__label {
            font-size: 16px;
        }
    }
</style>