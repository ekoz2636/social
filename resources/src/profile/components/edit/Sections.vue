<template>
    <aside>
        <ul class="sections-list">
            <li
                    v-for="section in sections"
                    :key="section.name"
                    class="section-item"
                    :class="{active: currentSection.name === section.name}">
                <a href="#" @click="changeSection(section.name)">{{ section.title }}</a>
            </li>
        </ul>
    </aside>
</template>

<script>
    import { mapGetters } from 'vuex';
    export default {
        name: "profile-edit-sections",
        computed: {
            ...mapGetters(['currentSection']),
            sections() {
                return this.$store.state.edit.sections;
            },
        },
        methods: {
            changeSection(name) {
                this.$store.dispatch('changeSection', name);
            },
        },
    }
</script>

<style lang="scss">
    @import "../../../../scss/main.scss";
    .sections-list {
        padding: 5px 0;
        width: 258px;
        background-color: #FFFFFF;
        border: 1px solid $border_second_gray;
        height: min-content;
        margin: 0 10px;

        .section-item {
            padding-left: 10px;
            height: 32px;

            &.active {
                background-color: #f0f2f5;
                border-left: 2px solid $button_blue;

                a {
                    color: #000000;
                    font-weight: 600;
                }
            }

            a {
                width: 100%;
                height: 100%;
                display: block;
                outline: none;
            }
        }
    }

    @media (max-width: $desktop_width) {
        .sections-list {
            width: 170px;
        }
    }

    @media (max-width: $tablet_width) {
        .sections-list {
            width: 100%;
            margin: 0;
            padding: 0;
        }
    }
</style>