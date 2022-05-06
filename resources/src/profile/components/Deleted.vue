<template>
    <div class="profile profile_deleted">
        <div class="profile-main__left">
            <div class="profile-main__avatar">
                <img
                        :src="user.avatar"
                        alt="Deleted user">
            </div>
        </div>
        <div class="profile-main__right">
            <div class="profile-main__common-info">
                <p>{{ text }}</p>
                <div v-if="isCurrentUser" class="button">
                    <a class="button__wrapper" href="/profile/restore">
                        <span class="button__label">Restore account</span>
                    </a>
                </div>
            </div>
        </div>
    </div>
</template>
<script>
    export default {
        name: "profile-deleted",
        props: {
            user: {
                type: Object,
                required: true,
            },
            text: {
                type: String,
                default: "The page was deleted.",
            },
            isCurrentUser: {
                type: Boolean,
                default: false,
            },
        },
    };
</script>
<style lang="scss">
    @import "../../../scss/main";
    .profile_deleted {
        width: 480px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin: auto;
    }

    @media (max-width: $tablet_width) {
        .profile_deleted {
            width: 100%;
            flex-direction: column;
        }
    }
</style>