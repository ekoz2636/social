import Vue from "vue";
import Vuex from "vuex";
import sessionMessages from "./modules/sessionMessages/index";

Vue.use(Vuex);

const store = new Vuex.Store({
    modules: {
        sessionMessages,
    },
});

export function useStore() {
    return store;
}
