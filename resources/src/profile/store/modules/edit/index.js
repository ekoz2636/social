import {
    SECTIONS_LIST,
    DEFAULT_SECTION_NAME,
    SECTION_MAIN_NAME,
    SECTION_OTHER_NAME
} from "../../../enums/sections";

const state = {
    sections: SECTIONS_LIST,
    currentSectionName: DEFAULT_SECTION_NAME,
};

const getters = {
    currentSection(state) {
        return state.sections[state.currentSectionName];
    },
    isMainSection() {
        return state.currentSectionName === SECTION_MAIN_NAME;
    },
    isOtherSection() {
        return state.currentSectionName === SECTION_OTHER_NAME;
    },
};

const mutations = {
    setSection(state, name) {
        state.currentSectionName = name;
    },
};

const actions = {
    changeSection({ commit }, name) {
        commit('setSection', name);
    },
};

export default {
    state,
    getters,
    actions,
    mutations,
};
