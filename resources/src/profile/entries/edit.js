import Vue from "vue";
import ProfileEdit from "../components/Edit";
import ProfileEditHeader from "../components/edit/Header";
import ProfileEditSections from "../components/edit/Sections";
import { useStore } from "../store";
import { init, initProfile } from "../../app";

const store = useStore();
init();
initProfile();

new Vue({
    el: '#profile-edit-sections-list',
    store,
    render: (h) => h(ProfileEditSections),
});

new Vue({
    el: '#profile-edit-header',
    store,
    render: (h) => h(ProfileEditHeader),
});

Vue.component('profile-edit', ProfileEdit);
new Vue({
    el: '#profile-edit',
    store,
});
