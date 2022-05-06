import { fetchDialogs, deleteDialog, restoreDialog } from "../../../api/list";
import Vue from 'vue';

const CHUNK_SIZE = 20;

const state = {
    dialogs: [],
    allLoaded: false,
    loading: false,
    owner: {},
};

const findById = (id) => state.dialogs.find(d => d.id === id);

const getters = {
    isDeleted: (state) => (id) => {
        return findById(id).deleted === true;
    },
};

const mutations = {
    loading(state) {
        state.loading = true;
    },
    dialogsLoaded(state, data) {
        state.dialogs = [ ...state.dialogs, ...data.dialogs ];
        state.owner = data.owner;
        state.loading = false;
    },
    dialogDeleted(state, id) {
        Vue.set(findById(id), 'deleted', true);
    },
    dialogRestored(state, id) {
        Vue.set(findById(id), 'deleted', false);
    },
};

const actions = {
    async loadDialogs({ commit }, offset) {
        commit('loading');
        const result = await fetchDialogs(offset);
        const { data, owner } = result;
        if (Object.keys(data).length < CHUNK_SIZE) {
            state.allLoaded = true;
        }

        commit('dialogsLoaded', { dialogs: data, owner: owner });
    },
    async deleteDialog({ commit }, id) {
        const res = await deleteDialog(id);
        if (res.status === 'success') {
            commit('dialogDeleted', id);
        }
    },
    async restoreDialog({ commit }, id) {
        const res = await restoreDialog(id);
        if (res.status === 'success') {
            commit('dialogRestored', id);
        }
    },
};

export default {
    state,
    getters,
    actions,
    mutations,
};
