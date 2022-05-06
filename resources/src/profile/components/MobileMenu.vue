<template>
    <nav class="mobile-menu">
        <div class="mobile-menu__icon-wrapper" @click="onIconClick">
            <svg xmlns="http://www.w3.org/2000/svg" class="mobile-menu__icon">
                <use v-if="isMenuOpen" xlink:href="#icon--ui__close">
                    <symbol id="icon--ui__close" viewBox="0 0 20 20">
                        <g fill-rule="evenodd">
                            <path d="M.397.397c.53-.53 1.389-.53 1.919 0l17.27 17.27a1.357 1.357 0 11-1.919 1.919L.397 2.316a1.357 1.357 0 010-1.919z"></path><path d="M19.603.397a1.357 1.357 0 00-1.919 0L.414 17.667a1.357 1.357 0 101.919 1.919l17.27-17.27c.53-.53.53-1.389 0-1.919z"></path>
                        </g>
                    </symbol>
                </use>
                <use v-else xlink:href="#icon--ui__hamburger">
                    <symbol id="icon--ui__hamburger" viewBox="0 0 16 12">
                        <path d="M0 0h16v2H0V0zm0 5h16v2H0V5zm0 5h16v2H0v-2z" fill="#FFFFFF"></path>
                    </symbol>
                </use>
            </svg>
        </div>
        <div class="mobile-menu__panel" v-show="isMenuOpen">
            <ul class="mobile-menu__list">
                <li class="mobile-menu__item">
                    <a href="/profile/view">
                <span class="mobile-menu__item-wrapper">
                    <span class="mobile-menu__item-icon mobile-menu__icon_home"></span>
                    <span class="mobile-menu__item-label"><span>My profile</span></span>
                </span>
                    </a>
                </li>
                <li class="mobile-menu__item">
                    <a href="/friends">
                <span class="mobile-menu__item-wrapper">
                    <span class="mobile-menu__item-icon mobile-menu__icon_friends"></span>
                    <span class="mobile-menu__item-label"><span>Friends</span></span>
                </span>
                    </a>
                </li>
                <li class="mobile-menu__item">
                    <a href="/dialogs">
                <span class="mobile-menu__item-wrapper">
                    <span class="mobile-menu__item-icon mobile-menu__icon_messages"></span>
                    <span class="mobile-menu__item-label"><span>Messages</span></span>
                </span>
                    </a>
                </li>
                <li class="mobile-menu__item">
                    <a href="/profile/settings">
                <span class="mobile-menu__item-wrapper">
                    <span class="mobile-menu__item-icon mobile-menu__icon_settings"></span>
                    <span class="mobile-menu__item-label"><span>Settings</span></span>
                </span>
                    </a>
                </li>
            </ul>
        </div>
    </nav>
</template>

<script>
    export default {
        name: "profile-menu",
        data() {
            return {
                isMenuOpen: false,
            }
        },
        methods: {
            onIconClick() {
                this.isMenuOpen = !this.isMenuOpen;
            },
        },
    }
</script>

<style lang="scss">
    @import "../../../scss/main.scss";

    .mobile-menu__panel {
        position: absolute;
        width: 100%;
        background-color: #FFFFFF;
        margin-top: 12px;
    }

    .mobile-menu__list {
        list-style-type: none;
    }

    .mobile-menu__item {
        font-size: 16px;
        border-top: 1px solid $border_second_gray;
        a {
            display: block;
            width: 100%;
            height: 100%;
            font-weight: 600;
            padding: 10px 0 10px 15px;
        }
    }

    .mobile-menu__icon {
        width: 20px;
        height: 20px;
        fill: #FFFFFF;
    }

    .mobile-menu__item-wrapper {
        .mobile-menu__icon_home {
            background: url('/images/profile_icons.svg') no-repeat 5px 4px;
        }
        .mobile-menu__icon_friends {
            background: url('/images/profile_icons.svg') no-repeat 5px -78px;
        }
        .mobile-menu__icon_messages {
            background: url('/images/profile_icons.svg') no-repeat 5px -23px;
        }
        .mobile-menu__icon_settings {
            background: url('/images/common_icons.png') no-repeat 7px -57px;
            height: 21px;
            margin-top: 2px;
        }
    }

    .mobile-menu__icon-wrapper {
        cursor: pointer;
    }

    @media (min-width: $tablet_width + 1px) {
        .mobile-menu {
            display: none;
        }
    }
</style>