<template>
    <h4 class="section-header">{{ currentSectionHeader }}</h4>
</template>

<script>
    export default {
        name: "profile-edit-header",
        computed: {
            currentSectionHeader() {
                return this.$store.getters.currentSection.title;
            },
        },
    }
</script>

<style lang="scss">
    @import '../../../../scss/main';

    .section-header {
        font-size: 16px;
        font-weight: 400;
        padding: 20px 10px;
        border-bottom: 1px solid $border_second_gray;
    }
</style>