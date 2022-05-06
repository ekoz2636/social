<template>
    <div class="dialog__top">
        <SearchBar
                v-show="searchView"
                :action="searchAction"
                :cancel="setDefaultViewMode"
                :found-count="found"
                class="tablet-short"
        >
        </SearchBar>
        <div v-show="defaultView" class="dialog__partner">
            <div class="dialog__back dialog__back">
                <a href="/dialogs">Back</a>
            </div>
            <div class="dialog__partner-main">
                <a
                   :href="partnerUrl">
                    <span class="dialog__partner-name">
                        {{ partnerFullname }}
                    </span>
                </a>
            </div>
            <div v-show="defaultView" class="dialog__partner-aside">
                <button class="dialog__search" title="Search in dialog" @click="setSearchViewMode"></button>
                <a
                    class="dialog__partner-icon"
                    :href="partnerUrl">
                    <img
                        :src="partner.avatar"
                        :alt="partnerFullname"
                    >
                </a>
            </div>
        </div>
        <div class="dialog__top-action" v-show="manageView">
            <div class="dialog__active-items">
                <span class="dialog__active-items-count">{{ activeCount }}</span>
                <div class="button-close" title="unmark" @click="resetActive"></div>
            </div>
            <div class="dialog__actions-list">
                <button class="star" title="mark as important"></button>
                <button class="delete" title="delete" @click="deleteMessages"></button>
                <button class="spam" title="this is spam"></button>
            </div>
        </div>
    </div>
</template>
<script>
    import views from '../enums/view';
    import SearchBar from '../../common/components/SearchBar';
    import { mapGetters } from 'vuex';

    export default {
        name: "dialog-header",
        components: {
            SearchBar,
        },
        props: {
            dialogId: {
                type: Number,
                required: true,
            },
            partner: {
                type: Object,
                required: true,
            },
        },
        computed: {
            ...mapGetters(['activeMessages', 'viewMode', 'previousViewMode', 'showedMessages', 'foundCount']),
            partnerUrl() {
                return '/profile/view?id=' + this.partner.id;
            },
            partnerFullname() {
                return this.partner.firstName + ' ' + this.partner.lastName;
            },
            defaultView() {
                return this.viewMode === views.VIEW_DEFAULT_MODE;
            },
            searchView() {
                return this.viewMode === views.VIEW_SEARCH_MODE;
            },
            manageView() {
                return this.viewMode === views.VIEW_MANAGE_MODE;
            },
            activeCount() {
                let count = this.activeMessages.length;

                return count === 1 ? `${count} message` : `${count} messages`;
            },
            found() {
                if (this.searchView && this.$store.state.dialog.searchText !== null) {
                    return this.foundCount;
                }

                return null;
            },
        },
        methods: {
            setDefaultViewMode() {
                this.$store.dispatch('changeViewMode', views.VIEW_DEFAULT_MODE);
            },
            setSearchViewMode() {
                this.$store.dispatch('changeViewMode', views.VIEW_SEARCH_MODE);
            },
            setManageViewMode() {
                this.$store.dispatch('changeViewMode', views.VIEW_MANAGE_MODE);
            },
            searchAction(event, search) {
                if (search) {
                    this.$store.dispatch('resetSearchResult');
                    this.$store.dispatch('saveSearchText', search);
                    this.$store.dispatch('searchMessages', {
                        dialogId: this.dialogId,
                    }).then(() => window.scrollTo({top: window.outerHeight}));
                }
            },
            deleteMessages() {
                this.$store.dispatch('deleteActiveMessages');
            },
            resetActive() {
                const active = this.$store.getters.activeMessages;
                active.forEach(id => this.$store.dispatch('toggleMessageActive', id));
                if (this.previousMode === views.VIEW_SEARCH_MODE) {
                    this.setSearchViewMode();
                } else {
                    this.setDefaultViewMode();
                }
            },
        },
    };
</script>
<style lang="scss">
    @import "../../../scss/main.scss";

    $dialog_partner_top_margin: 11px;

    .dialog__top {
        height: $header_height;
        border-bottom: 1px solid $border_second_gray;
        position: fixed;
        width: $content_inner_width;
        background-color: #ffffff;
        margin-top: -$dialog_partner_top_margin;
        border-top: $dialog_partner_top_margin solid $bg_main_gray;
        z-index: 50;
    }

    .dialog__back {
        width: 20%;
        height: inherit;
        float: left;

        a {
            display: block;
            padding: 16px 20px 15px 40px;
            background: url('data:image/svg+xml;charset=utf-8,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20width%3D%229%22%20height%3D%2216%22%20viewBox%3D%220%200%209%2016%22%3E%3Cpath%20fill%3D%22%23828A99%22%20d%3D%22M8%2015.9c-.2%200-.4-.1-.6-.3l-7-7c-.3-.3-.3-.9%200-1.2l7-7c.3-.3.9-.3%201.2%200%20.3.3.3.9%200%201.2l-6.4%206.4%206.4%206.4c.3.3.3.9%200%201.2-.2.2-.4.3-.6.3z%22%20opacity%3D%22.7%22%2F%3E%3C%2Fsvg%3E') 15px 16px no-repeat;
            color: #818d99;
            font-size: 14px;

            &:hover {
                background: url('data:image/svg+xml;charset=utf-8,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20width%3D%229%22%20height%3D%2216%22%20viewBox%3D%220%200%209%2016%22%3E%3Cpath%20fill%3D%22%23828A99%22%20d%3D%22M8%2015.9c-.2%200-.4-.1-.6-.3l-7-7c-.3-.3-.3-.9%200-1.2l7-7c.3-.3.9-.3%201.2%200%20.3.3.3.9%200%201.2l-6.4%206.4%206.4%206.4c.3.3.3.9%200%201.2-.2.2-.4.3-.6.3z%22%20opacity%3D%22.7%22%2F%3E%3C%2Fsvg%3E') 15px 16px no-repeat, linear-gradient(90deg, #f0f2f5 50%, #fff);
            }
        }
    }

    .dialog__top-action {
        display: flex;
        height: inherit;
        padding: 0 15px;
        justify-content: flex-start;
    }

    .dialog__active-items {
        display: inherit;
        cursor: pointer;
        width: 100px;
        align-items: center;
        .dialog__active-items-count {
            flex-grow: 3;
            font-weight: 600;
        }
        &:hover {
            .dialog__active-items button.close:before {
                opacity: 1;
            }
        }
    }

    .dialog__actions-list {
        display: inherit;
        flex-grow: 1;
        align-items: center;
        button {
            width: 36px;
        }
    }

    .dialog__partner {
        display: flex;
        justify-content: space-between;
    }

    .dialog__partner-main {
        text-align: center;
        height: inherit;
        float: left;
        align-self: center;
        flex-grow: 2;
        a {
            color: #000000;
        }
    }

    .dialog__partner-name {
        font-weight: 600;
        display: block;
    }

    .dialog__partner-aside {
        width: 20%;
        height: inherit;
        display: flex;
        justify-content: space-evenly;
        img {
            width: 30px;
            height: 30px;
            border-radius: 50%;
        }
    }

    .dialog__search {
        position: relative;
        width: $square_button_size;
        height: $square_button_size;
        background-color: #FFFFFF;
        border: none;
        align-self: center;
        &:before {
            @include pseudo;
            opacity: 0.7;
            background: url('data:image/svg+xml;charset=utf-8,%3Csvg height%3D"24" viewBox%3D"0 0 24 24" width%3D"24" xmlns%3D"http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg"%3E%3Cpath d%3D"m20.7 19.3-3.1-3.1c.9-1.2 1.4-2.6 1.4-4.2 0-3.9-3.1-7-7-7s-7 3.1-7 7 3.1 7 7 7c1.6 0 3-.5 4.2-1.4l3.1 3.1c.2.2.5.3.7.3s.5-.1.7-.3c.4-.4.4-1 0-1.4zm-13.7-7.3c0-2.8 2.2-5 5-5s5 2.2 5 5-2.2 5-5 5-5-2.2-5-5z" fill%3D"%23828a99"%2F%3E%3C%2Fsvg%3E') 0 0 no-repeat;
            cursor: pointer;
        }
        &:hover {
            &:before {
                opacity: 1;
            }
        }
    }

    .dialog__partner-icon {
        height: inherit;
        display: inline-block;
        align-self: center;
    }

    @media (max-width: $desktop_width) {
        .dialog__top {
            width: 640px;
        }
    }

    @media (max-width: $tablet_width) {
        .dialog__top {
            width: 100%;
        }

        .search-messages {
            width: 150px;
        }
    }
</style>