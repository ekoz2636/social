<template>
    <div class="messages">
        <div v-show="hasInfo" class="messages__info">
            {{ info }}
        </div>
        <div v-show="hasNotice" class="messages__notice">
            {{ notice }}
        </div>
        <ul v-show="hasErrors" class="messages__errors">
            <li
                    v-for="(error, index) in errors"
                    :key="index"
                    class="messages__errors-item"
            >
                {{ error }}
            </li>
        </ul>
    </div>
</template>

<script>
    export default {
        name: "session-messages",
        props: {
            externalInfo: String,
            externalNotice: String,
            externalErrors: Object,
        },
        watch: {
            info(val) {
                if (val !== null) {
                    setTimeout(() => {
                        this.$store.dispatch('newInfo', null);
                    }, 5000);
                }
            },
            notice(val) {
                if (val !== null) {
                    setTimeout(() => {
                        this.$store.dispatch('newNotice', null);
                    }, 5000);
                }
            },
            errors(val) {
                if (val !== []) {
                    setTimeout(() => {
                        this.$store.dispatch('cleanErrors');
                    }, 5000);
                }
            },
        },
        mounted() {
            if ('' !== this.externalInfo) {
                this.$store.dispatch('newInfo', this.externalInfo);
            }

            if ('' !== this.externalNotice) {
                this.$store.dispatch('newNotice', this.externalNotice);
            }

            if (Object.keys(this.externalErrors).length > 0) {
                for (let field in this.externalErrors) {
                    for (let n in this.externalErrors[field]) {
                        this.$store.dispatch('newError', this.externalErrors[field][n]);
                    }
                }
            }
        },
        computed: {
            hasInfo() {
                return this.$store.state.sessionMessages.info !== null;
            },
            hasNotice() {
                return this.$store.state.sessionMessages.notice !== null;
            },
            hasErrors() {
                return this.$store.state.sessionMessages.errors.length > 0;
            },
            info() {
                return this.$store.state.sessionMessages.info;
            },
            notice() {
                return this.$store.state.sessionMessages.notice;
            },
            errors() {
                return this.$store.state.sessionMessages.errors;
            },
        },
    }
</script>

<style lang="scss">
    .messages {
        position: fixed;
        right: 10px;
        width: 300px;
    }

    .messages__info, .messages__notice, .messages__errors {
        -webkit-border-radius: 2px;
        -moz-border-radius: 2px;
        border-radius: 2px;
        padding: 10px 5px;
        margin-bottom: 5px;
        -webkit-box-shadow: 0 0 4px 4px #dbd6d6;
        -moz-box-shadow: 0 0 4px 4px #dbd6d6;
        box-shadow: 0 0 4px 4px #dbd6d6;
    }

    .messages__info {
        background-color: #effaed;
        border: 1px solid #afd4a9;
    }

    .messages__notice {
        background-color: #f9f6e7;
        border: 1px solid #ddca72;
    }

    .messages__errors {
        border: 1px solid #f2ab99;
        background-color: #ffefe9;
        list-style-type: none;
    }
</style>