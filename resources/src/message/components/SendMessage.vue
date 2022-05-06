<template>
    <div class="send-message">
        <div class="send-message__textbox">
            <form-input
                    v-model="text"
                    name="message-text"
                    title="type new message here"
                    placeholder="Write message..."
            />
        </div>
        <div class="send-message__actions">
            <button
                    v-if="hasActionTypeSend"
                    class="send-message__send"
                    @click="send"
            >
            </button>
        </div>
    </div>
</template>

<script>
    import FormInput from "../../common/components/FormInput";
    import { EventBus } from "../../common/helpers/event-bus";

    const ACTION_SEND = 'send';

    export default {
        name: "send-message",
        components: { FormInput },
        props: {
            dialogId: {
                type: Number,
                required: true,
            },
            actions: {
                type: Array,
                default: () => [ ACTION_SEND ],
            },
        },
        data() {
            return {
                text: '',
            }
        },
        computed: {
            hasActionTypeSend() {
                return this.actions.indexOf(ACTION_SEND) !== -1;
            },
        },
        methods: {
            async send() {
                await this.$store.dispatch('sendMessage', {text: this.text, dialogId: this.dialogId});
                this.text = '';
                EventBus.$emit('message-added');
            },
        },
    }
</script>

<style lang="scss">
    @import '../../../scss/main.scss';
    @import '../../../scss/dialogs.scss';

    .send-message {
        height: $send_message_height;
    }

    .send-message__textbox {
        float: left;

        input {
            width: 500px;
        }
    }

    .send-message__actions {
        width: 150px;
        float: left;
        padding-left: 8px;

        .send-message__send {
            width: 32px;
            height: 32px;
            position: relative;
            background: none;
            border: none;
            cursor: pointer;
            opacity: 0.7;

            &:hover {
                opacity: 1;
            }

            &:before {
                @include pseudo;
                background: url('data:image/svg+xml;charset=utf-8,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20width%3D%2224%22%20height%3D%2224%22%20viewBox%3D%220%200%2024%2024%22%3E%3Cpath%20fill%3D%22%23828A99%22%20d%3D%22M4.7%2015.8c-.7%201.9-1.1%203.2-1.3%203.9-.6%202.4-1%202.9%201.1%201.8%202.1-1.1%2012-6.7%2014.3-7.9%202.9-1.6%202.9-1.5-.2-3.2-2.3-1.4-12.2-6.8-14-7.9s-1.7-.6-1.2%201.8c.2.8.6%202.1%201.3%203.9.5%201.3%201.6%202.3%203%202.5l5.8%201.1c.1%200%20.1.1.1.1s0%20.1-.1.1l-5.8%201.1c-1.3.4-2.5%201.3-3%202.7z%22%2F%3E%3C%2Fsvg%3E') 50% no-repeat;
            }
        }
    }

    @media (max-width: $desktop_width) {
        .send-message__actions {
            width: 30px;
        }
    }

    @media (max-width: $tablet_width) {
        .send-message__textbox {
            width: 90%;
            input {
                width: 100%;
                padding: 0;
            }
        }
        .send-message__actions {
            width: 10%;
            padding: 0;
        }
    }
</style>