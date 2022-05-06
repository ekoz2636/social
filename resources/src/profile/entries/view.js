import Vue from "vue";
import ProfileMain from "../components/Main";
import ProfileDeleted from "../components/Deleted";
import { init, initProfile } from "../../app";

init();
initProfile();

const isDeleted = document.querySelector('#profile-deleted') !== null;
if (isDeleted) {
    initDeletedProfileComponent();
} else {
    initProfileComponent();
}

function initDeletedProfileComponent() {
    const dataset = document.querySelector('#profile-deleted').dataset;
    const props = {
        user: JSON.parse(dataset.user),
        isCurrentUser: JSON.parse(dataset.isCurrentUser),
        text: dataset.text,
    };
    new Vue({
        el: '#profile-deleted',
        render: (h) => h(ProfileDeleted, {props: {...props}}),
    });
}

function initProfileComponent() {
    const dataset = document.querySelector('#profile-main').dataset;
    const profileProps = {
        user: JSON.parse(dataset.user),
        isCurrentUser: JSON.parse(dataset.isCurrentUser),
    };

    new Vue({
        el: '#profile-main',
        render: (h) => h(ProfileMain, {props: {...profileProps}}),
    });
}