import Vue from "vue";
import Vuex from "vuex";
import list from "./modules/list";
import dialog from "./modules/view";
import sessionMessages from "../../common/store/modules/sessionMessages";

Vue.use(Vuex);

const store = new Vuex.Store({
    modules: {
        dialog,
        sessionMessages,
        list,
    },
});

export function useStore() {
    return store;
}

export default store;
