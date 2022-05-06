<template>
    <div class="edit-sections">
        <form v-show="isMainSection" method="POST" ref="form">
            <slot></slot>
            <div class="section-fields">
                <div class="section-fields__wrapper">
                    <div class="section-fields__group">
                        <label>Change email</label>
                        <form-input
                                name="email"
                                type="text"
                                placeholder="Email"
                                v-model="email"
                        />
                    </div>
                    <div class="section-fields__group visibility-mode">
                        <label>Visibility mode</label>
                        <div class="section-fields__group-value">
                            <select
                                    class="form-select visibility"
                                    id="visibility-mode"
                                    name="visibility-mode"
                                    title="Visibility mode"
                                    autocomplete="off"
                                    v-model="visibility"
                            >
                                <option
                                        v-for="item in visibilityOptions"
                                        :key="item.id"
                                        :value="item.id">
                                    {{ item.title }}
                                </option>
                            </select>
                        </div>
                    </div>
                    <div class="section-fields__group password">
                        <label>Change password</label>
                        <div class="section-fields__group-value password">
                            <form-input
                                    name="password"
                                    type="password"
                                    placeholder="Current password"
                                    v-model="password"
                            />
                            <form-input
                                    name="new_password"
                                    type="password"
                                    placeholder="New password"
                                    v-model="newPassword"
                            />
                            <form-input
                                    name="new_password_confirmation"
                                    type="password"
                                    placeholder="Confirm new password"
                                    v-model="newPasswordConf"
                            />
                        </div>
                    </div>
                </div>
            </div>
            <div class="profile-edit__section-buttons">
                <primary-button type="button" @click.native="save">Save</primary-button>
            </div>
        </form>
    </div>
</template>

<script>
    import FormInput from "../../common/components/FormInput";
    import PrimaryButton from "../../common/components/PrimaryButton";
    import { VISIBILITY_OPTIONS } from "../../profile/enums/visibility";
    import { changePassword, settingsSave } from "../api/settings";

    export default {
        name: "profile-settings",
        components: {PrimaryButton, FormInput},
        props: {
            user: {
                type: Object,
                required: true,
            },
        },
        data() {
            return {
                email: this.user.email,
                visibility: this.user.visibilityMode,
                password: '',
                newPassword: '',
                newPasswordConf: '',
            }
        },
        computed: {
            visibilityOptions() {
                return VISIBILITY_OPTIONS;
            },
            currentSection() {
                return this.$store.getters.currentSection;
            },
            isMainSection() {
                return this.$store.getters.isMainSection;
            },
            isOtherSection() {
                return this.$store.getters.isOtherSection;
            },
        },
        methods: {
            async save() {
                this.$store.dispatch('cleanMessages');

                let formData = new FormData();
                formData.append('_token', this.$refs.form.elements._token.value);
                formData.append('email', this.email);
                formData.append('visibilityMode', this.visibility);

                const { data } = await settingsSave(formData);

                this.email = data.email;
                this.visibility = data.visibilityMode;

                if (this.newPassword.length > 0) {
                    await this.changePassword();
                }

                this.$store.dispatch('newInfo', 'Settings have been saved');
            },
            async changePassword() {
                if (this.newPassword !== this.newPasswordConf) {
                    this.$store.dispatch('newError', 'Password confirmation is incorrect');

                    return;
                }

                if (this.password.length === 0) {
                    this.$store.dispatch('newError', 'Current password is required');

                    return;
                }

                if (this.password === this.newPassword) {
                    this.$store.dispatch('newError', 'New password must not be the same as current password');

                    return;
                }

                let formData = new FormData();
                formData.append('_token', this.$refs.form.elements._token.value);
                formData.append('password', this.password);
                formData.append('new_password', this.newPassword);
                formData.append('new_password_confirmation', this.newPasswordConf);

                await changePassword(formData);

                this.password = this.newPassword = this.newPasswordConf = '';
            },
        },
    }
</script>

<style lang="scss">
    .form-select.visibility {
        max-width: 220px;
    }

</style>