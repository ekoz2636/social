import view from '../../../enums/view';
import {
    searchMessages,
    fetchMessages,
    deleteMessages,
    sendMessage
} from "../../../../message/api";
import Vue from 'vue';

const CHUNK_SIZE = 20;
const state = {
    view: {
        mode: view.VIEW_DEFAULT_MODE,
        previousMode: null,
    },
    messages: [],
    foundMessages: [],
    partner: null,
    owner: null,
    allLoaded: {
        messages: false,
        foundMessages: false,
    },
    loading: false,
    searchText: null,
};

const getters = {
    isActive: (state) => (id) => {
        const messages = getters.showedMessages(state);
        let message = messages.find(msg => msg.id === id);

        return message.active === true;
    },
    activeMessages: (state) => {
        let messages = getters.showedMessages(state);

        return messages.filter(m => m.active === true);
    },
    viewMode: (state) => state.view.mode,
    previousViewMode: (state) => state.view.previousMode,
    foundCount: (state) => state.foundMessages.length,
    showSearchResult: (state) => ((state.view.mode === view.VIEW_SEARCH_MODE || (state.view.mode === view.VIEW_MANAGE_MODE && state.view.previousMode === view.VIEW_SEARCH_MODE)) && getters.foundCount(state) > 0),
    showedMessages: (state) => getters.showSearchResult(state) ? state.foundMessages : state.messages,
    allLoaded: (state) => getters.showSearchResult(state) ? state.allLoaded.foundMessages : state.allLoaded.messages,
};

const mutations = {
    setViewMode(state, mode) {
        state.view.previousMode = state.view.mode;
        state.view.mode = mode;
    },
    loading(state) {
        state.loading = true;
    },
    messagesLoaded(state, data) {
        state.partner = data.partner;
        state.owner = data.owner;
        data.messages.forEach((message) => state.messages = [message, ...state.messages]);
        if (data.messages.length < CHUNK_SIZE) {
            state.allLoaded.messages = true;
        }

        state.loading = false;
    },
    messagesDeleted(state) {
        const active = getters.activeMessages(state);
        active.forEach(a => Vue.set(state.messages.find(msg => msg.id === a.id), 'deleted', true));
        active.forEach(id => {
            if (state.foundMessages.find(msg => msg.id === id) !== undefined) {
                Vue.set(state.foundMessages.find(msg => msg.id === id), 'deleted', true)
            }
        });
    },
    changeMessageActiveFlag(state, id) {
        const messages = getters.showedMessages(state);
        let message = messages.find(msg => msg.id === id);
        Vue.set(message, 'active', message.active !== true);
    },
    searchCompleted(state, data) {
        data.forEach((message) => state.foundMessages = [message, ...state.foundMessages]);
        if (data.length < CHUNK_SIZE) {
            state.allLoaded.foundMessages = true;
        }

        state.loading = false;
    },
    setSearchText(state, text) {
        state.searchText = text;
    },
    resetSearchText(state) {
        state.searchText = null;
    },
    clearFoundMessages(state) {
        state.foundMessages = {};
        state.allLoaded.foundMessages = false;
    },
    messageSent(state, data) {
        state.messages.push(data);
    },
    messageReceived(state, message) {
        state.messages.push(message);
    },
};

const actions = {
    changeViewMode({ commit }, mode) {
        if (getters.viewMode(state) !== mode) {
            commit('setViewMode', mode);
            if (mode !== view.VIEW_SEARCH_MODE) {
                commit('resetSearchText');
            }
        }
    },
    async loadMessages({ commit }, payload) {
        commit('loading');
        const response = await fetchMessages(payload.dialogId, payload.offset);
        const { data, partner, owner } = response;
        commit('messagesLoaded', { messages: data, partner: partner, owner: owner });
    },
    toggleMessageActive({ commit }, id) {
        commit('changeMessageActiveFlag', id);
    },
    async deleteActiveMessages({ commit }) {
        const activeIds = getters.activeMessages(state).map(msg => msg.id);
        const res = await deleteMessages(activeIds);
        if (res.status === 'success') {
            commit('messagesDeleted');
            activeIds.forEach(id => commit('changeMessageActiveFlag', id));
            commit('setViewMode', view.VIEW_DEFAULT_MODE);
        }
    },
    saveSearchText({ commit }, text) {
        commit('setSearchText', text);
    },
    async searchMessages({ commit }, payload) {
        commit('loading');
        const offset = payload.offset !== undefined ? payload.offset : 0;
        const { data } = await searchMessages(payload.dialogId, state.searchText, offset);
        commit('searchCompleted', data);
    },
    resetSearchResult({ commit }) {
        commit('resetSearchText');
        commit('clearFoundMessages');
    },
    async sendMessage({ commit }, payload) {
        const { data } = await sendMessage(payload.dialogId, payload.text);
        commit('messageSent', data);
    },
    receiveMessage({ commit }, message) {
        commit('messageReceived', message);
    },
};

export default {
    state,
    getters,
    actions,
    mutations,
};
