import Vue from "vue";
import DialogHeader from "../components/Header";
import MessagesList from "../../message/components/List";
import store from "../store";
import { init, initProfile } from "../../app";
import SendMessage from "../../message/components/SendMessage";

init();
initProfile();

const headerDataset = document.querySelector('#dialog-header').dataset;
const headerProps = {
    dialogId: ~~headerDataset.dialogId,
    partner: JSON.parse(headerDataset.partner),
};
new Vue({
    el: '#dialog-header',
    store,
    render: (h) => h(DialogHeader, {props: {...headerProps }}),
});

const url = new URL(window.location);
const params = new URLSearchParams(url.searchParams);
const dialogId = params.get('id');

store.dispatch('loadMessages', { dialogId: dialogId, offset: 0 }).then(() => {
    const dataset = document.querySelector('#messages-list').dataset;
    const listProps = { dialogId: ~~dataset.dialogId, partnerDialogId: ~~dataset.partnerDialogId };
    new Vue({
        el: '#messages-list',
        store,
        render: (h) => h(MessagesList, {props: {...listProps }}),
    });
});

const sendDataset = document.querySelector('#send-message').dataset;
const sendProps = {
    dialogId: ~~sendDataset.dialogId,
};
new Vue({
    el: '#send-message',
    store,
    render: (h) => h(SendMessage, {props: {...sendProps }}),
});