<template>
    <div class="search-bar__wrapper">
        <span class="search-bar__icon"></span>
        <input
                v-model="search"
                type="text"
                class="form-input search-bar__input"
                placeholder="Search..."
                :class="{error: foundCount === 0}"
                @keypress="searchKeyPressed"
        >
        <primary-button class="search-bar__search-button" @click.native="action($event, search)">Search</primary-button>
        <secondary-button class="search-bar__cancel-button" @click.native="cancel">Cancel</secondary-button>
    </div>
</template>

<script>
    import PrimaryButton from "./PrimaryButton";
    import SecondaryButton from "./SecondaryButton";
    export default {
        name: "search-bar",
        components: { SecondaryButton, PrimaryButton },
        props: {
            action: {
                type: Function,
                required: true,
            },
            cancel: {
                type: Function,
            },
            foundCount: {
                type: Number,
                default: null,
            },
        },
        data() {
            return {
                search: '',
            }
        },
        methods: {
            searchKeyPressed(event) {
                if (event.keyCode === 13) {
                    this.action(event, this.search);
                }
            },
        },
    }
</script>

<style lang="scss">
    @import "../../../scss/main.scss";

    .search-bar__wrapper {
        display: flex;
        justify-content: space-between;
        align-items: center;
        cursor: default;
        width: 51%;
        height: 100%;
    }
    .search-bar__icon {
        cursor: default;
        display: inline-block;
        vertical-align: middle;
        width: 32px;
        height: 32px;
        &:before {
            cursor: default;
            position: relative;
            display: inline-block;
            left: 0;
            top: 0;
            width: $square_button_size;
            height: $square_button_size;
            opacity: 0.7;
            content: '';
            background: url('data:image/svg+xml;charset=utf-8,%3Csvg height%3D"24" viewBox%3D"0 0 24 24" width%3D"24" xmlns%3D"http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg"%3E%3Cpath d%3D"m20.7 19.3-3.1-3.1c.9-1.2 1.4-2.6 1.4-4.2 0-3.9-3.1-7-7-7s-7 3.1-7 7 3.1 7 7 7c1.6 0 3-.5 4.2-1.4l3.1 3.1c.2.2.5.3.7.3s.5-.1.7-.3c.4-.4.4-1 0-1.4zm-13.7-7.3c0-2.8 2.2-5 5-5s5 2.2 5 5-2.2 5-5 5-5-2.2-5-5z" fill%3D"%23828a99"%2F%3E%3C%2Fsvg%3E') 0 0 no-repeat;
        }
        &:hover {
            &:before {
                opacity: 1;
            }
        }
    }

    .search-bar__input {
        border: none;
        padding: 15px 0;
        cursor: default;
        &.error {
            color: #ff0033;
            &.error::placeholder {
                color: #000000;
            }
        }
    }

    .search-bar__search-button, .search-bar__cancel-button {
        height: 32px;
    }

    @media (max-width: $tablet_width) {
        .tablet-short input {
            width: 50%;
        }
    }
</style>