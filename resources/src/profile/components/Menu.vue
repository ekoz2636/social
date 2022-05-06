<template>
    <nav class="profile-menu">
        <ul>
            <li class="menu-list__item">
                <a href="/profile/view">
                <span class="menu-list__item-wrapper">
                    <span class="menu-list__icon menu-list__icon_home"></span>
                    <span class="menu-list__item-label"><span>My profile</span></span>
                </span>
                </a>
            </li>
            <li class="menu-list__item">
                <a href="/friends">
                <span class="menu-list__item-wrapper">
                    <span class="menu-list__icon menu-list__icon_friends"></span>
                    <span class="menu-list__item-label"><span>Friends</span></span>
                </span>
                </a>
            </li>
            <li class="menu-list__item">
                <a href="/dialogs">
                <span class="menu-list__item-wrapper">
                    <span class="menu-list__icon menu-list__icon_messages"></span>
                    <span class="menu-list__item-label"><span>Messages</span></span>
                </span>
                </a>
            </li>
            <li class="menu-list__item menu-list__item_more">
                <a href="/profile/settings">
                <span class="menu-list__item-wrapper">
                    <span class="menu-list__icon menu-list__icon_settings"></span>
                    <span class="menu-list__item-label"><span>Settings</span></span>
                </span>
                </a>
            </li>
        </ul>
    </nav>
</template>

<script>
    export default {
        name: "profile-menu"
    }
</script>

<style lang="scss">
    @import "../../../scss/main.scss";

    .profile-menu {
        width: 170px;
        padding: 0;
        margin: 0;

        ul {
            list-style-type: none;
            position: fixed;
            width: inherit;
        }
        .menu-list__item {
            a {
                display: block;
                padding: 2px 0;
                &:hover {
                    background-color: $bg_blue_light;
                }
            }
        }

        .menu-list__item-wrapper {
            display: flex;
            justify-content: space-between;
            height: 25px;

            .menu-list__item-label {
                display: inline-flex;
                justify-content: center;
                flex-direction: column;
                width: 100%;
            }

            .menu-list__icon {
                width: 35px;
                height: 25px;
                display: block;
                float: left;
            }

            .menu-list__icon_home {
                background: url('/images/profile_icons.svg') no-repeat 5px 4px;
            }

            .menu-list__icon_friends {
                background: url('/images/profile_icons.svg') no-repeat 5px -78px;
            }

            .menu-list__icon_messages {
                background: url('/images/profile_icons.svg') no-repeat 5px -23px;
            }

            .menu-list__icon_settings {
                background: url('/images/common_icons.png') no-repeat 7px -57px;
                height: 21px;
                margin-top: 2px;
            }
        }

        .menu-list__item_more {
            border-top: 1px solid $border_second_gray;
            margin-top: 5px;
            padding-top: 5px;
        }
    }

    @media (max-width: $desktop_width) {
        .profile-menu {
            width: 133px;
        }
    }

    @media (max-width: $tablet_width) {
        .profile-menu {
            display: none;
        }
    }
</style>