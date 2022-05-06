<template>
    <ul ref="messages" class="dialog__messages-list">
        <li v-for="(message, id) in messages"
            :key="id">
            <message-item
                    v-if="!message.deleted"
                    :message-id="message.id"
                    :type="message.type"
                    :text="message.text"
                    :read-at="message.readAt"
                    :created-at="message.createdAt"
                    :updated-at="message.updatedAt"
                    :partner="partner"
                    :owner="owner"
            />
        </li>
    </ul>
</template>

<script>
    import MessageItem from "./MessageItem";
    import { mapGetters } from 'vuex';
    import { EventBus } from "../../common/helpers/event-bus";
    import { TYPE_INCOMING} from "../../message/enums/type";
    import Echo from "laravel-echo"

    export default {
        name: "messages-list",
        components: { MessageItem },
        props: {
            dialogId: {
                type: Number,
                required: true,
            },
            partnerDialogId: {
                type: Number,
                required: true,
            },
        },
        mounted() {
            this.scrollToBottom();
            this.messagesScrollHandler();
            EventBus.$on('message-added', this.scrollToBottom);
            this.initPusher();
        },
        computed: {
            ...mapGetters(['viewMode', 'foundCount', 'previousViewMode', 'showedMessages', 'allLoaded', 'showSearchResult']),
            messages() {
                return this.showedMessages;
            },
            dialog() {
                return this.$store.state.dialog;
            },
            owner() {
                return this.dialog.owner;
            },
            partner() {
                return this.dialog.partner;
            },
        },
        methods: {
            messagesScrollHandler() {
                const loadEventHeightOffset = 200;

                window.onscroll = async () => {
                    let needLoadMore = window.pageYOffset <= loadEventHeightOffset;
                    if (needLoadMore && !this.dialog.loading && !this.allLoaded) {
                        const count = Object.keys(this.showedMessages).length;
                        if (this.showSearchResult) {
                            await this.$store.dispatch('searchMessages', {
                                dialogId: this.dialogId,
                                offset: count,
                            });
                        } else {
                            await this.$store.dispatch('loadMessages', {
                                dialogId: this.dialogId,
                                offset: count,
                            });
                        }

                        const newCount = Object.keys(this.showedMessages).length;
                        if (newCount > count) {
                            this.alignScrollPosition(newCount, count);
                        }
                    }
                }
            },
            alignScrollPosition(count, prevCount) {
                if (count === 0) {
                    this.scrollToBottom();

                    return;
                }

                let msgHeight = Math.ceil(this.$el.getBoundingClientRect().height / count);
                let scrollTo = msgHeight * (count - prevCount);
                window.scrollTo({top: scrollTo});
            },
            scrollToBottom() {
                window.scrollTo({top: this.$refs.messages.scrollHeight});
            },
            initPusher() {
                window.Pusher = require('pusher-js');
                const key = process.env.MIX_PUSHER_APP_KEY.replace(/"/g, '');
                const cluster = process.env.MIX_PUSHER_APP_CLUSTER.replace(/"/g, '');
                window.Echo = new Echo({
                    broadcaster: 'pusher',
                    key: key,
                    cluster: cluster,
                });
                const sortedIds = [~~this.dialogId, ~~this.partnerDialogId].sort();
                window.Echo.private(`dialog.${sortedIds[0]}.${sortedIds[1]}`)
                    .listen('.message-sent', (data) => {
                        if (data.receiverMessage.dialogId === this.dialogId) {
                            this.receiveMessage(data.receiverMessage);
                        }
                });
            },
            async receiveMessage(message) {
                await this.$store.dispatch('receiveMessage', {
                    id: message.id,
                    type: TYPE_INCOMING,
                    text: message.text,
                    readAt: null,
                    createdAt: message.createdAt,
                    updatedAt: message.createdAt,
                });
                this.scrollToBottom();
            }
        },
    }
</script>

<style lang="scss">
    @import '../../../scss/dialogs';

    .dialog__messages-list {
        overflow-y: hidden;
        background-color: #FFFFFF;
        padding-top: $header_height;
        padding-bottom: $send_message_height + $send_message_vertical_padding;
    }

    @media (max-width: $tablet_width) {
        width: 100%;
    }
</style>