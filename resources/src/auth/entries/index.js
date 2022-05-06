import Vue from "vue";
import AuthForm from "../../auth/components/AuthForm";
import { init } from "../../app";

const store = init();
Vue.component('auth-form', AuthForm);
new Vue({
    el: '#auth-form',
    store,
});