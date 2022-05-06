<template>
    <div class="message" :class="[typeClass, {active: active}]" @click="toggleActive">
        <div class="message__check-flag"></div>
        <div class="message__avatar-block">
            <a :href="partnerUrl" v-if="isIncoming">
                <img :src="partner.avatar" :alt="partner.firstName">
            </a>
            <a href="/profile/view" v-else>
                <img :src="owner.avatar" :alt="owner.firstName">
            </a>
        </div>
        <div class="message__main-block">
            <div class="message__main-block-inner">
                <div class="message__main-block-header">
                    <a :href="partnerUrl" v-if="isIncoming">
                        <span>{{ partner.firstName }}</span>
                    </a>
                    <a href="/profile/view" v-else>
                        <span>{{ owner.firstName }}</span>
                    </a>
                </div>
                <div class="message__main-block-text">
                    <span>{{ text }}</span>
                </div>
            </div>
            <div class="message__main-block-time">
                <span :title="createdAtFullDate">{{ createdAtFormatted }}</span>
                <span v-if="updated" :title="updatedAtFormatted">(Upd)</span>
            </div>
        </div>
    </div>
</template>

<script>
    import { TYPE_INCOMING } from "../enums/type";
    import Datetime from "../../common/helpers/datetime";
    import view from "../../dialog/enums/view";
    import { mapGetters } from 'vuex';
    import moment from 'moment';
    export default {
        name: "message-item",
        props: {
            messageId: {
                type: Number,
                required: true,
            },
            type: {
                type: Boolean,
                required: true,
            },
            text: {
                type: String,
                required: true,
            },
            readAt: {
                type: String,
            },
            createdAt: {
                type: String,
                required: true,
            },
            updatedAt: {
                type: String,
                default: null
            },
            partner: {
                type: Object,
                required: true,
            },
            owner: {
                type: Object,
                required: true,
            },
        },
        computed: {
            ...mapGetters(['showedMessages', 'isActive', 'previousViewMode']),
            messages() {
                return this.showedMessages;
            },
            typeClass() {
                return this.isIncoming ? 'message_incoming' : 'message_outgoing';
            },
            partnerUrl() {
                return '/profile/view?id=' + this.partner.id;
            },
            isIncoming() {
                return this.type === TYPE_INCOMING;
            },
            updated() {
                return this.createdAt !== this.updatedAt;
            },
            createdAtFormatted() {
                return (new Datetime(this.createdAt)).format();
            },
            createdAtFullDate() {
                return moment(this.createdAt).format('YYYY-MM-DD HH:mm');
            },
            updatedAtFormatted() {
                if (!this.updated) {
                    return null;
                }

                return 'Updated: ' + moment(this.updatedAt).format('YYYY-MM-DD HH:mm');
            },
            active() {
                return this.isActive(this.messageId);
            },
        },
        methods: {
            toggleActive() {
                this.$store.dispatch('toggleMessageActive', this.messageId);
                for (let id in this.messages) {
                    if (this.messages[id].active === true) {
                        this.$store.dispatch('changeViewMode', view.VIEW_MANAGE_MODE);

                        return;
                    }
                }

                if (this.previousViewMode === view.VIEW_SEARCH_MODE) {
                    this.$store.dispatch('changeViewMode', view.VIEW_SEARCH_MODE);
                } else {
                    this.$store.dispatch('changeViewMode', view.VIEW_DEFAULT_MODE);
                }
            },
        },
    }
</script>

<style lang="scss">
    @import "../../../scss/main.scss";

    $message_main_width: 720px;
    $message_time_width: 60px;

    .message {
        float: left;
        padding: 6px 20px 0 40px;
        display: flex;
        position: relative;
        z-index: 10;
        cursor: pointer;

        &.active {
            background-color: #edf0f5;
            display: block;
            opacity: 1;
            .message__check-flag {
                display: block;
                opacity: 1;
            }
        }

        &:hover {
            .message__check-flag {
                display: block;
                opacity: 0.7;
            }
        }
    }

    .message__check-flag {
        position: absolute;
        width: 17px;
        height: 17px;
        top: 9px;
        left: 11px;
        background: url('/images/msg_check.png') no-repeat;
        display: none;
    }

    .message__avatar-block {
        float: left;
        width: 40px;
        padding-right: 10px;

        img {
            width: 36px;
            height: 36px;
            border-radius: 50%;
        }
    }

    .message__main-block {
        width: $message_main_width;
        display: flex;
    }

    .message__main-block-inner {
        width: $message_main_width - $message_time_width;
    }

    .message__main-block-time {
        width: $message_time_width;
        text-align: right;
        color: #6f7985;
    }

    @media (max-width: $desktop_width) {
        .message__main-block {
            width: 530px;
        }
        .message__main-block-inner {
            width: 470px;
        }
    }

    @media (max-width: $tablet_width) {
        .message {
            padding-right: 0;
            padding-left: 8%;
            width: 92%;
        }
        .message__main-block {
            width: 90%;
        }
        .message__main-block-inner {
            width: 90%;
        }
        .message__main-block-time {
            width: 10%;
        }
    }

    @media (max-width: 550px) {
        .message__main-block {
            width: 80%;
        }
    }
</style>