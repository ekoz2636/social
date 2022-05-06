<template>
    <div class="auth-login">
        <div class="auth-login__form">
            <form action="/auth/authenticate" method="POST">
                <slot></slot>
                <div class="auth__form-field">
                    <form-input
                            name="email"
                            type="email"
                            title="email"
                            placeholder="Email"
                            autofocus="autofocus"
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
                <div class="auth__form-field auth__form-field_justified">
                    <primary-button>Sign in</primary-button>
                    <a href="/auth/reset">Forgot your password?</a>
                </div>
            </form>
        </div>
    </div>
</template>

<script>
    import FormInput from '../../../common/components/FormInput';
    import PrimaryButton from '../../../common/components/PrimaryButton';
    export default {
        name: "Login",
        components: { FormInput, PrimaryButton },
    }
</script>

<style lang="scss">
    @import '../../../../scss/main';

    .auth-login__form {
        width: 250px;
        margin: auto;

        label {
            color: $main_font_black;
        }
    }
</style>