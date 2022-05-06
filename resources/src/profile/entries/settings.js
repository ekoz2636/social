import Vue from "vue";
import ProfileSettings from "../components/Settings";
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

Vue.component('profile-settings', ProfileSettings);
new Vue({
    el: '#profile-settings',
    store,
});
