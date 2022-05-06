<template>
    <div class="modal" v-if="isShow">
        <div class="modal__wrapper">
            <div class="modal__header">
                <div class="modal__header-text">
                    <span>{{ headerText }}</span>
                </div>
                <div class="button-close" @click="hide"></div>
            </div>
            <div class="modal__main">
                <div class="modal__main-text">
                    <span>{{ text }}</span>
                </div>
            </div>
            <div class="modal__bottom">
                <div class="modal__buttons">
                    <button
                            v-for="(button, index) in buttons"
                            :key="index"
                            :class="'modal__button modal__button_' + button.type"
                            @click="buttonClick(button.type)"
                    >
                        {{ button.text }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
    import { BUTTON_OK } from "../../common/plugins/modal/buttons";
    export default {
        name: "modal",
        data() {
            return {
                isShow: false,
                headerText: '',
                text: '',
                buttons: [BUTTON_OK],
                resolve: undefined,
            }
        },
        methods: {
            show() {
                this.isShow = true;
            },
            hide() {
                this.isShow = false;
            },
            buttonClick(type) {
                if (type === 'ok' || type === 'yes') {
                    this.resolve();
                } else if (type === 'no') {
                    this.hide();
                }
            },
        },
    }
</script>

<style lang="scss">
    @import "../../../scss/main.scss";
    $modal_bottom_light_gray: #fafbfc;

    .modal {
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0, 0, 0, 0.2);
        z-index: 999;
        overflow: hidden;
    }

    .modal__wrapper {
        width: 500px;
        height: auto;
        margin: auto;
        position: relative;
        top: 50%;
        -webkit-transform: translateY(-50%);
        -moz-transform: translateY(-50%);
        -ms-transform: translateY(-50%);
        -o-transform: translateY(-50%);
        transform: translateY(-50%);
    }

    .modal__header {
        background: #5b88bd;
        height: 54px;
        line-height: 54px;
        font-size: 14px;
        -webkit-border-radius: 4px 4px 0 0;
        -moz-border-radius: 4px 4px 0 0;
        border-radius: 4px 4px 0 0;

        .button-close {
            position: absolute;
            top: 15px;
            right: 13px;

            &:before {
                background: url('/images/cross.png') no-repeat 6px 6px;
                opacity: 0.75;
            }

            &:hover {
                &:before {
                    opacity: 1;
                }
            }
        }
    }

    .modal__header-text {
        padding: 0 49px 0 25px;
        color: #ffffff;
    }

    .modal__main {
        background: #ffffff;
        color: #000000;
        padding: 20px 25px;
    }

    .modal__bottom {
        background: $modal_bottom_light_gray;
        border-top: 1px solid #e7e8ec;
        border-radius: 0 0 4px 4px;
        padding: 14px 23px 14px 25px;
    }

    .modal__buttons {
        height: 29px;
        text-align: right;
    }

    /** BUTTONS **/
    .modal__button {
        width: 80px;
        margin-left: 10px;
        -webkit-border-radius: 4px;
        -moz-border-radius: 4px;
        border-radius: 4px;
        padding: 5px 0;
        cursor: pointer;
        font-size: 12px;
    }

    .modal__button_yes {
        background-color: $button_blue;
        border: 1px $button_blue solid;
        color: #FFF;

        &:hover {
            background: #5b88bd;
        }

        &:active {
            background: #4872a3;
        }
    }

    .modal__button_cancel {
        background: $modal_bottom_light_gray;
        border: none;
        color: #2a5885;

        &:hover {
            background: #e5ebf1;
        }
    }

    @media (max-width: $tablet_width) {
        .modal__wrapper {
            width: 300px;
            font-size: 16px;
        }
        .modal__header-text {
            font-size: 18px;
        }
        .modal__buttons {
            display: flex;
            justify-content: space-evenly;
        }
        .modal__button {
            padding: 0;
            margin: 0;
            font-size: 16px;
        }
    }
</style>