import Vue from "vue";
import ProfileHeader from "./common/components/ProfileHeader";
import ProfileMenu from "./profile/components/Menu";
import MobileMenu from "./profile/components/MobileMenu";
import { useStore } from "./common/store";
import SessionMessages from "./common/components/SessionMessages";
import modal from "./common/plugins/modal";

function initHeader(store) {
    const dataset = document.querySelector('#main-header').dataset;
    const props = {user: JSON.parse(dataset.user)};
    new Vue({
        el: '#main-header',
        store,
        render: (h) => h(ProfileHeader, {props: {...props}}),
    });
}

function initSessionMessages(store) {
    const selector = document.querySelector('#messages');
    if (selector === null) {
        return;
    }

    const dataset = selector.dataset;
    const props = {
        externalInfo: dataset.externalInfo,
        externalNotice: dataset.externalNotice,
        externalErrors: JSON.parse(dataset.externalErrors),
    };
    new Vue({
        el: '#messages',
        store,
        render: (h) => h(SessionMessages, {props: {...props}}),
    });
}

export function init() {
    const store = useStore();
    initHeader(store);
    initSessionMessages(store);
    Vue.use(modal);

    return store;
}

export function initProfile() {
    new Vue({
        el: '#profile-menu',
        render: (h) => h(ProfileMenu),
    });
    new Vue({
        el: '#mobile-menu',
        render: (h) => h(MobileMenu),
    });
}