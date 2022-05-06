<template>
    <div class="dialog-item">
        <div class="dialog-item-wrapper" :class="{deleted: deleted}">
            <div class="dialog-item-left">
                <a :href="partnerProfileUrl">
                    <img
                            :src="partner.avatar"
                            :alt="partnerFullName"
                    >
                </a>
            </div>
            <div class="dialog-item-right">
                <a class="dialog-item-link" :href="dialogUrl">
                    <div class="dialog-item-message">
                        <span class="dialog-item-partner">
                            {{ partnerFullName }}
                        </span>
                        <span class="dialog-item-main-message-block">
                                <span v-if="messageOutgoing" class="dialog__message-image">
                                    <img :src="userAvatar" alt="avatar">
                                </span>
                            <span class="dialog-item-main-message-text">
                                    {{ messageTextLimited }}
                            </span>
                        </span>
                    </div>
                    <div class="dialog-item-updated">
                        <span class="dialog-item-time">
                                {{ messageDateFormatted }}
                        </span>
                    </div>
                    <div @click.prevent="deleteDialog" class="button-close" title="Delete"></div>
                </a>
            </div>
        </div>
        <div class="dialog-item-deleted" v-if="deleted">
            <a href="#" @click.prevent="restoreDialog">restore</a>
        </div>
    </div>
</template>

<script>
    import { TYPE_OUTGOING } from "../../message/enums/type";
    import Datetime from "../../common/helpers/datetime";

    const MAX_LENGTH = 190;

    export default {
        name: "dialog-item",
        props: {
            dialogId: {
                type: Number,
                required: true,
            },
            partner: {
                type: Object,
                required: true,
            },
            messageDate: {
                type: String,
                required: true,
            },
            message: {
                type: Object,
                default: null,
            },
            userAvatar: {
                type: String,
            }
        },
        computed: {
            partnerProfileUrl() {
                return `/profile/view?id=${this.partner.id}`;
            },
            partnerFullName() {
                return `${this.partner.firstName} ${this.partner.lastName}`;
            },
            dialogUrl() {
                return `/dialog?id=${this.dialogId}`;
            },
            messageOutgoing() {
                return this.message !== null && this.message.type === TYPE_OUTGOING;
            },
            messageDateFormatted() {
                return (new Datetime(this.messageDate)).format();
            },
            deleted() {
                return this.$store.getters.isDeleted(this.dialogId);
            },
            messageTextLimited() {
                if (this.message === null) {
                    return null;
                }

                if (this.message.text.length > MAX_LENGTH) {
                    return this.message.text.substr(0, MAX_LENGTH - 1) + '...';
                }

                return this.message.text;
            },
        },
        methods: {
            async deleteDialog() {
                try {
                    await this.$confirm(
                        'Are you sure want to delete this dialog? All messages will be deleted.'
                    );
                    this.$store.dispatch('deleteDialog', this.dialogId);
                } catch (e) {
                }
            },
            restoreDialog() {
                this.$store.dispatch('restoreDialog', this.dialogId);
            },
        },
    }
</script>

<style lang="scss">
    @import "../../../scss/main.scss";
    $button_close_tablet_size: 12px;

    .dialog-item {
        position: relative;
        padding: 5px 0 5px 20px;
        border-bottom: 1px solid $border_second_gray;
        &:hover {
            background-color: #f5f7fa;
        }
    }

    .dialog-item-wrapper {
        display: flex;
    }

    .dialog-item-left {
        padding-right: 14px;

        a {
            display: block;
            width: 100%;
            height: 100%;

            img {
                width: 50px;
                height: 50px;
                -webkit-border-radius: 50%;
                -moz-border-radius: 50%;
                border-radius: 50%;
            }
        }
    }

    .dialog-item-right {
        width: 746px;
        font-size: 13px;
        position: relative;

        .button-close {
            display: none;
            position: absolute;
            width: 12px;
            height: 12px;
            right: 5px;
            top: 3px;
            &:before {
                background-position: 0 0;
                -webkit-background-size: 7px 7px;
                background-size: 7px 7px;
            }
            &:hover {
                opacity: 1;
            }
        }

        &:hover {
            .button-close {
                display: block;
            }
        }

    }

    .dialog-item-link {
        color: #4e5966;
        width: 100%;
        height: 100%;
        display: block;
        position: relative;
    }

    .dialog-item-partner {
        display: inline-block;
        font-weight: 600;
        margin-bottom: 7px;
        color: #222;
    }

    .dialog-item-message {
        width: 86%;
        height: 100%;
        float: left;
    }

    .dialog-item-main-message-block {
        display: flex;
    }

    .dialog-item-updated {
        width: 9%;
        height: 100%;
        float: right;
        padding-right: 30px;

        span {
            float: right;
            text-align: right;
        }
    }

    .dialog-item-deleted {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background-color: $bg_main_gray;
        opacity: 0.9;
        display: flex;
        align-items: center;
        justify-content: flex-end;

        a {
            padding-right: 30px;
        }
    }

    @media (max-width: $desktop_width) {
        .dialog-item-right .button-close {
            display: block;
            width: $button_close_tablet_size;
            height: $button_close_tablet_size;
            &:before {
                opacity: 1;
                -webkit-background-size: $button_close_tablet_size $button_close_tablet_size;
                background-size: $button_close_tablet_size $button_close_tablet_size;
            }
        }
        .dialog-item-updated {
            padding-right: 4%;
        }
    }
    @media (max-width: $tablet_width) {
        .dialog-item {
            padding: 10px 0;
        }
        .dialog-item-right {
            width: 100%;
        }
        .dialog-item-partner {
            font-size: 16px;
        }
        .dialog-item-main-message-text,
        .dialog-item-time {
            font-size: 14px;
        }
    }
    @media (max-width: 500px) {
        .dialog-item-message {
            width: 85%;
        }
        .dialog-item-updated {
            padding-right: 6%;
        }
    }
</style>