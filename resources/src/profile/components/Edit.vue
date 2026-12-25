<template>
    <div class="edit-sections">
        <form v-show="isMainSection" enctype="multipart/form-data" ref="form">
            <slot></slot>
            <div class="section-fields">
                <div class="section-fields__wrapper">
                    <div class="section-fields__group section-fields__group_avatar">
                        <label>Avatar</label>
                        <div class="section-fields__group-value">
                            <img :src="avatar" alt="current account avatar">
                            <input
                                class="form-file"
                                name="avatar"
                                type="file"
                                @change="changeAvatar"
                            />
                        </div>
                    </div>
                    <div class="section-fields__group">
                        <label>First name</label>
                        <form-input
                                name="firstName"
                                placeholder="First name"
                                v-model="firstName"
                        />
                    </div>
                    <div class="section-fields__group">
                        <label>Lastname</label>
                        <form-input
                                name="lastName"
                                placeholder="Lastname"
                                v-model="lastName"
                        />
                    </div>
                    <div class="section-fields__group">
                        <label>Date of birth</label>
                        <div class="form-date form-date_inline">
                            <div class="form-select-wrapper">
                                <select
                                        class="form-select day-of-birth"
                                        name="dayOfBirth"
                                        title="Day of birth"
                                        v-model="dayOfBirth"
                                >
                                    <option
                                            v-for="item in daysInMonthList"
                                            :key="item"
                                            :value="item"
                                    >
                                        {{ item }}
                                    </option>
                                </select>
                            </div>
                            <div class="form-select-wrapper">
                                <select
                                        class="form-select month-of-birth"
                                        name="monthOfBirth"
                                        title="Month of birth"
                                        v-model="monthOfBirth"
                                >
                                    <option
                                            v-for="item in months"
                                            :key="item"
                                            :value="findMonthNumber(item)"
                                            :selected="monthOfBirth === findMonthNumber(item)"
                                            :data-current="monthOfBirth"
                                    >
                                        {{ item }}
                                    </option>
                                </select>
                            </div>
                            <div class="form-select-wrapper">
                                <select
                                        class="form-select year-of-birth"
                                        name="yearOfBirth"
                                        title="Year of birth"
                                        v-model="yearOfBirth"
                                >
                                    <option
                                            v-for="item in yearsList"
                                            :key="item"
                                            :value="item">
                                        {{ item }}
                                    </option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="section-fields__group">
                        <label>About</label>
                        <textarea title="Tell something about you" name="about" v-model="about" cols="30" rows="10"></textarea>
                    </div>

                </div>
            </div>
            <div class="profile-edit__section-buttons">
                <primary-button type="button" @click.native="save">Save</primary-button>
            </div>
        </form>
        <form v-show="isOtherSection" ref="form">
            <slot></slot>
            <div class="profile-edit__section-buttons">
                <primary-button type="button" @click.native="save">Save</primary-button>
            </div>
        </form>
    </div>
</template>

<script>
    import PrimaryButton from "../../common/components/PrimaryButton";
    import FormInput from "../../common/components/FormInput";
    import Birthdate from "../../common/mixins/Birthdate";
    import { saveEdit } from "../api/edit";

    export default {
        name: "profile-edit",
        mixins: [Birthdate],
        components: { PrimaryButton, FormInput },
        props: {
            user: {
                type: Object,
                required: true,
            },
        },
        data() {
            return {
                firstName: this.user.firstName,
                lastName: this.user.lastName,
                dayOfBirth: this.user.dayOfBirth,
                monthOfBirth: this.user.monthOfBirth,
                yearOfBirth: this.user.yearOfBirth,
                about: this.user.about,
                avatar: this.user.avatar,
                newAvatarFile: null,
            }
        },
        computed: {
            currentSection() {
                return this.$store.getters.currentSection;
            },
            isMainSection() {
                return this.$store.getters.isMainSection;
            },
            isOtherSection() {
                return this.$store.getters.isOtherSection;
            },
            daysInMonthList() {
                return this.daysInMonth(this.monthOfBirth, this.yearOfBirth);
            },
            yearsList() {
                return this.years(this.fromYear);
            },
        },
        methods: {
            async save() {
                let formData = new FormData();
                formData.append('_token', this.$refs.form.elements._token.value);
                formData.append('firstName', this.firstName);
                formData.append('lastName', this.lastName);
                // FormData turns null into the "null" string, so send an empty value instead
                formData.append('dayOfBirth', this.dayOfBirth === null ? '' : this.dayOfBirth);
                formData.append('monthOfBirth', this.monthOfBirth === null ? '' : this.monthOfBirth);
                formData.append('yearOfBirth', this.yearOfBirth === null ? '' : this.yearOfBirth);
                formData.append('about', this.about === null ? '' : this.about);
                if (this.newAvatarFile !== null) {
                    formData.append('avatar', this.newAvatarFile);
                }

                this.$store.dispatch('cleanMessages');

                const { data } = await saveEdit(formData);

                this.firstName = data.firstName;
                this.lastName = data.lastName;
                this.dayOfBirth = data.dayOfBirth;
                this.monthOfBirth = data.monthOfBirth;
                this.yearOfBirth = data.yearOfBirth;
                this.about = data.about;
                this.avatar = data.avatar;
                this.newAvatarFile = null;
                this.$store.dispatch('newInfo', 'Profile has been saved');
            },
            changeAvatar(event) {
                let files = event.target.files || event.dataTransfer.files;
                if (files.length === 0) {
                    return;
                }

                this.newAvatarFile = files[0];
            },
        },
    }
</script>

<style lang="scss">
</style>