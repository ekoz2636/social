<template>
    <ul class="dialogs-list">
        <li v-for="(dialog) in dialogs"
            :key="dialog.id">
            <dialog-item
                    :dialog-id="dialog.id"
                    :partner="dialog.partner"
                    :message-date="dialog.updatedAt"
                    :message="dialog.message"
                    :user-avatar="owner.avatar"
            />
        </li>
    </ul>
</template>

<script>
    import DialogItem from "./DialogItem";
    export default {
        name: "dialogs-list",
        components: { DialogItem },
        mounted() {
            this.dialogsScrollHandler();
        },
        computed: {
            dialogs() {
                return this.$store.state.list.dialogs;
            },
            owner() {
                return this.$store.state.list.owner;
            },
        },
        methods: {
            dialogsScrollHandler() {
                const loadEventHeightOffset = 200;

                window.onscroll = () => {
                    let loadMore = Math.max(window.pageYOffset, document.documentElement.scrollTop, document.body.scrollTop) + window.innerHeight + loadEventHeightOffset >= document.documentElement.offsetHeight;
                    if (loadMore && !this.$store.state.list.loading && !this.$store.state.list.allLoaded) {
                        this.$store.dispatch('loadDialogs', this.$store.state.list.dialogs.length);
                    }
                }
            },
        },
    }
</script>

<style lang="scss">
    @import "../../../scss/dialogs.scss";

    .dialogs-list {
        width: $content_inner_width;
        margin-bottom: $dialogs_bottom_margin;
        background-color: #FFFFFF;
    }

    @media (max-width: $desktop_width) {
        .dialogs-list {
            width: 590px;
        }
    }

    @media (max-width: $tablet_width) {
        .dialogs-list {
            width: 100%;
        }
    }
</style>