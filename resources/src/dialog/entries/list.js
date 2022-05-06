import Vue from "vue";
import DialogsList from "../components/List";
import store from "../store";
import { init, initProfile } from "../../app";

store.dispatch('loadDialogs', 0);

init();
initProfile();

Vue.component('dialogs-list', DialogsList);
new Vue({
    el: '#dialogs-list',
    store,
});