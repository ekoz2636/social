<template>
    <div @click="toggleProfilePopup" class="header__profile">
        <div class="header__profile-info top-right">
            <div class="header__profile-popup-header" v-if="auth">
                <span class="header__profile-label">{{ user.firstName }}</span>
                <img :src="user.avatar" :alt="user.firstName" />
                <span class="arrow"></span>
                <div class="header__profile-popup" v-if="profilePopupShowed">
                    <a href="/profile/view">My profile</a>
                    <div class="border"></div>
                    <a href="/profile/edit">Edit profile</a>
                    <a href="/profile/settings">Settings</a>
                    <div class="border"></div>
                    <a href="/auth/logout">Log out</a>
                </div>
            </div>
        </div>
    </div>
</template>
<script>
    export default {
        name: "profile-header",
        props: {
            user: {
                type: Object,
            },
        },
        data() {
            return {
                profilePopupShowed: false,
            }
        },
        computed: {
            auth() {
                return this.user !== null;
            },
        },
        methods: {
            toggleProfilePopup() {
                this.profilePopupShowed = !this.profilePopupShowed;
            },
        },
    };
</script>
<style lang="scss">
    @import "../../../scss/main.scss";
    .header__profile-wrapper {
        height: 100%;
        display: block;
    }

    .header__profile {
        height: 100%;
        &:hover,
        &:active {
            background: #3d6898;
        }
        &:active {
            span.arrow {
                opacity: 1;
            }
        }
    }

    .header__profile-info.top-right {
        position: relative;
        top: 50%;
        -webkit-transform: translateY(-50%);
        -moz-transform: translateY(-50%);
        -ms-transform: translateY(-50%);
        -o-transform: translateY(-50%);
        transform: translateY(-50%);
    }

    .header__profile-popup-header {
        display: flex;
        align-items: center;
        cursor: pointer;

        img {
            width: 28px;
            height: 28px;
            padding: 0 5px;
            -webkit-border-radius: 50%;
            -moz-border-radius: 50%;
            border-radius: 50%;
        }
        span.arrow {
            width: 8px;
            height: 4px;
            opacity: 0.45;
        }
    }

    .header__profile-label {
        font-weight: 600;
        color: #ffffff;
        font-size: 12px;
    }

    .header__profile-popup {
        position: absolute;
        top: 44px;
        right: 0;
        width: 160px;
        background: #ffffff;
        border: 1px solid #c5d0db;
        padding: 4px 0;

        a {
            display: block;
            height: 30px;
            color: $main_font_blue;
            padding: 0 15px;
            line-height: 2;
            &:hover {
                background: #e4eaf0;
            }
        }

        .border {
            margin: 4px 13px;
        }
    }

    @media (max-width: $tablet_width) {
        .header__profile-label,
        .header__profile-popup {
            font-size: 16px;
        }
    }
</style>