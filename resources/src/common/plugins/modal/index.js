import Modal from "../../components/Modal";
import { BUTTON_NO, BUTTON_YES } from "../modal/buttons";

export default {
    install(Vue) {
        Vue.component('modal', Modal);
        let vm = new Vue({
            el: 'modal'
        });

        Vue.prototype.$confirm = (text, title = 'Are you sure?') => {
            return new Promise((resolve, reject) => {
                vm.$refs.modal.headerText = title;
                vm.$refs.modal.text = text;
                vm.$refs.modal.buttons = [BUTTON_YES, BUTTON_NO];
                vm.$refs.modal.resolve = resolve;

                vm.$refs.modal.show();
            })
                .finally(() => vm.$refs.modal.hide());
        };
    }
}