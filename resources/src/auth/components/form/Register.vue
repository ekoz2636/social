<template>
    <div class="auth-register">
        <div class="auth-register__form">
            <form action="/auth/register" method="POST">
                <slot></slot>
                <div class="auth__form-field">
                    <form-input
                            name="firstName"
                            title="first name"
                            placeholder="Your first name"
                            required
                    />
                </div>
                <div class="auth__form-field">
                    <form-input
                            name="lastName"
                            title="last name"
                            placeholder="Your last name"
                            required
                    />
                </div>
                <div class="auth__form-group">
                    <div class="form-birthdate-group">
                        <label>Date of birth</label>
                        <div class="form-date">
                            <div class="form-select-wrapper">
                                <select
                                        v-model="dayOfBirth"
                                        class="form-select form-select_day"
                                        name="dayOfBirth"
                                        title="Day of birth"
                                >
                                    <option value>Day</option>
                                    <option v-for="item in daysInMonthList" :key="item" :value="item">{{ item }}</option>
                                </select>
                            </div>
                            <div class="form-select-wrapper">
                                <select
                                        v-model="monthOfBirth"
                                        class="form-select form-select_month"
                                        name="monthOfBirth"
                                        title="Month of birth"
                                >
                                    <option value>Month</option>
                                    <option
                                            v-for="item in months"
                                            :key="item"
                                            :value="findMonthNumber(item)"
                                    >{{ item }}</option>
                                </select>
                            </div>
                            <div class="form-select-wrapper">
                                <select
                                        v-model="yearOfBirth"
                                        class="form-select form-select_year"
                                        name="yearOfBirth"
                                        title="Year of birth"
                                >
                                    <option value>Year</option>
                                    <option v-for="item in yearsList" :key="item" :value="item">{{ item }}</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="auth__form-field">
                    <form-input
                            name="email"
                            type="email"
                            title="email"
                            placeholder="Email"
                            required
                    />
                </div>
                <div class="auth__form-field">
                    <form-input
                            name="password"
                            type="password"
                            title="password"
                            placeholder="Password"
                            required
                    />
                </div>
                <div class="auth__form-field">
                    <form-input
                            name="password_confirmation"
                            type="password"
                            title="password confirmation"
                            placeholder="Confirm your password"
                            required
                    />
                </div>
                <div class="auth__form-field_last">
                    <primary-button whole-width>Sign up</primary-button>
                </div>
            </form>
        </div>
    </div>
</template>

<script>
    import FormInput from '../../../common/components/FormInput';
    import PrimaryButton from '../../../common/components/PrimaryButton';
    import Birthdate from '../../../common/mixins/Birthdate';
    export default {
        name: "Login",
        components: { FormInput, PrimaryButton },
        mixins: [Birthdate],
        data() {
            return {
                dayOfBirth: null,
                monthOfBirth: null,
                yearOfBirth: null
            };
        },
        computed: {
            daysInMonthList() {
                return this.daysInMonth(this.monthOfBirth, this.yearOfBirth);
            },
            yearsList() {
                return this.years(this.fromYear);
            },
        },
    }
</script>

<style lang="scss">
    @import '../../../../scss/main';

    .auth-register__form {
        width: 250px;
        margin: auto;

        label {
            color: $main_font_black;
        }
    }
</style>