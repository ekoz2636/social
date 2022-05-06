const state = {
    info: null,
    notice: null,
    errors: [],
};

const getters = {
};

const mutations = {
    setInfo(state, message) {
        state.info = message;
    },
    setNotice(state, message) {
        state.notice = message;
    },
    addError(state, message) {
        state.errors.push(message);
    },
    removeErrors(state) {
        state.errors = [];
    },
};

const actions = {
    newInfo({ commit }, message) {
        commit('setInfo', message);
    },
    newNotice({ commit }, message) {
        commit('setNotice', message);
    },
    newError({ commit }, message) {
        commit('addError', message);
    },
    cleanErrors({ commit }) {
        commit('removeErrors');
    },
    cleanMessages({ commit }) {
        commit('removeErrors');
        commit('setInfo', null);
        commit('setNotice', null);
    },
};

export default {
    state,
    getters,
    actions,
    mutations,
};
