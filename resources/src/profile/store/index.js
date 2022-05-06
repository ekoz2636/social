import Vue from "vue";
import Vuex from "vuex";
import edit from "./modules/edit";
import sessionMessages from "../../common/store/modules/sessionMessages";

Vue.use(Vuex);

const store = new Vuex.Store({
    modules: {
        edit,
        sessionMessages,
    },
});

export function useStore() {
    return store;
}

export default store;
