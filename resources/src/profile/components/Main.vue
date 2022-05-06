<template>
    <div class="profile-main">
        <div class="profile-main__left">
            <div class="profile-main__avatar">
                <img :src="user.avatar"
                     :alt="fullName">
                <link-button
                        v-if="isCurrentUser"
                        link="/profile/edit"
                        text="Edit profile"
                />
            </div>
        </div>
        <div class="profile-main__right">
            <div class="profile-main__common-info">
                <div class="profile-main__common-info-top">
                    <div class="profile-main__fullname">
                        <h2>{{ fullName }}</h2>
                    </div>
                    <div class="profile-main__status">
                        <span>{{ isOnlineText }}</span>
                    </div>
                </div>
                <hr v-if="hasDateOfBirth">
                <div class="profile-info-block" v-if="hasDateOfBirth">
                    <span class="profile-info-block__info-label">Date of birth</span>
                    <span class="profile-info-block__info-value">{{ birthdate }}</span>
                </div>
                <hr v-if="hasAbout">
                <div class="profile-info-block" v-if="hasAbout">
                    <span class="profile-info-block__info-label">About</span>
                    <span class="profile-info-block__info-value">{{ user.about }}</span>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
    import LinkButton from "../../common/components/LinkButton";
    import moment from 'moment';
    import { BIRTHDATE_FORMAT } from "../../profile/formats/birthdate";
    export default {
        name: "profile-main",
        components: { LinkButton },
        props: {
            user: {
                type: Object,
                required: true,
            },
            isCurrentUser: {
                type: Boolean,
                default: false,
            },
        },
        computed: {
            fullName() {
                return this.user.firstName + ' ' + this.user.lastName;
            },
            isOnlineText() {
                return this.user.isOnline ? 'Online' : 'Offline';
            },
            hasDateOfBirth() {
                return this.user.dayOfBirth !== null &&
                    this.user.monthOfBirth !== null &&
                    this.user.yearOfBirth !== null;
            },
            hasAbout() {
                return this.user.about !== null;
            },
            birthdate() {
                return moment(`${this.user.yearOfBirth}-${this.user.monthOfBirth}-${this.user.dayOfBirth}`, BIRTHDATE_FORMAT).format('DD MMM YYYY');
            },
        },
    }
</script>

<style lang="scss">
    @import "../../../scss/main";
    $profile_label_color: #939393;
    $fullname_width: 70%;

    .profile-main {
        width: $content_inner_width;
        display: flex;
        justify-content: space-between;
    }

    .profile-main__left {
        width: 230px;
        float: left;
    }

    .profile-main__right {
        width: 550px;
        float: right;
    }

    .profile-main__avatar,
    .profile-main__common-info {
        padding: 15px;
        background-color: #FFFFFF;
    }

    .profile-main__avatar img {
        width: 200px;
        height: 200px;
    }

    .profile-main__right hr {
        margin: 10px 0;
        border-top: 1px solid #e7e8ec;
        border-bottom: none;
    }

    .profile-main__common-info-top {
        height: 30px;
    }

    .profile-main__fullname {
        width: $fullname_width;
        float: left;
        height: inherit;
    }

    .profile-main__status {
        float: right;
        width: 100% - $fullname_width;
        text-align: right;
        color: $profile_label_color;
        height: inherit;
    }

    .profile-info-block {
        display: flex;
        justify-content: space-between;
    }

    .profile-info-block__info-label {
        color: $profile_label_color;
        flex-grow: 1;
    }

    .profile-info-block__info-value {
        flex-grow: 5;
        max-width: 385px;
    }

    .profile-main__fullname h2 {
        font-weight: 400;
    }

    @media (max-width: $desktop_width) {
        .profile-main__right {
            width: unset;
            margin-right: 5px;
        }
        .profile-info-block__info-label {
            padding-right: 10px;
        }
    }
    @media (max-width: $tablet_width) {
        .profile-main {
            flex-direction: column;
        }
        .profile-main__left {
            width: 100%;
        }
        .profile-main__avatar {
            img {
                width: 100%;
                height: 100%;
            }
        }
        .profile-main__fullname h2 {
            font-weight: 600;
        }
        .profile-info-block {
            font-size: 16px;
            line-height: 1.5;
        }
    }
</style>