<template>
    <div class="auth__wrapper">
        <div class="auth__headers">
            <h3 class="auth__header" :class="{auth__header_active: isLogin}">
                <a class="auth__header-title" href="/" @click.prevent="toggleView">Login</a>
            </h3>
            <h3 class="auth__header" :class="{auth__header_active: !isLogin}">
                <a class="auth__header-title" href="/" @click.prevent="toggleView">Register</a>
            </h3>
        </div>
        <keep-alive>
            <component :is="authComponent"><slot></slot></component>
        </keep-alive>
    </div>
</template>
<script>
    import Login from './form/Login';
    import Register from './form/Register';
    const VIEW_LOGIN = 'login';
    const VIEW_REGISTER = 'register';
    export default {
        name: "auth-form",
        components: { Login, Register },
        data() {
            return {
                currentView: VIEW_LOGIN,
            };
        },
        computed: {
            isLogin() {
                return this.currentView === VIEW_LOGIN;
            },
            authComponent() {
                return this.isLogin ? Login : Register;
            },
        },
        methods: {
            toggleView() {
                this.currentView = this.isLogin ? VIEW_REGISTER : VIEW_LOGIN;
            },
        },
    };
</script>
<style lang="scss">
    @import "../../../scss/main";
    $between_inputs: 17px;

    .auth__wrapper {
        width: 370px;
        margin: auto;
        background-color: #FFF;
        -webkit-border-radius: 2px;
        -moz-border-radius: 2px;
        border-radius: 2px;
        -webkit-box-shadow: 0 1px 0 0 #d7d8db, 0 0 0 1px #e3e4e8;
        -moz-box-shadow: 0 1px 0 0 #d7d8db, 0 0 0 1px #e3e4e8;
        box-shadow: 0 1px 0 0 #d7d8db, 0 0 0 1px #e3e4e8;
    }

    .auth__headers {
        width: 180px;
        margin: auto;
        padding: 15px 0;
        display: flex;
        justify-content: space-around;
    }

    .auth__header {
        display: inline-block;
    }

    .auth__header_active .auth__header-title {
        color: #000000;
    }

    .auth__form-field, .auth__form-group {
        margin-bottom: $between_inputs;

        a:hover, a:visited, a:active, a:focus {
            text-decoration: underline;
            color: $main_font_blue;
        }
    }

    .form-birthdate-group label {
        display: inline-block;
        margin-bottom: 5px;
    }

    .auth__form-field {
        text-align: center;

        input {
            width: 232px;
        }
    }

    .auth__form-field_justified {
        display: inline-block;
        margin-bottom: $between_inputs;
    }

    .auth__form-field_last {
        padding-bottom: $between_inputs;
    }

    .auth__header-title {
        color: $main_font_black;

        &.active {
            color: #000;
        }
    }

    .form-select_day {
        width: 66px;
    }

    .form-select_month {
        width: 108px;
    }

    .form-select_year {
        width: 68px;
    }
</style>