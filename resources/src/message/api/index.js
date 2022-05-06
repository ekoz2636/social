import { request } from "../../common/api";

export function searchMessages(dialogId, text, offset) {
    return request({
        url: '/api/messages/search',
        params: { dialogId, text, offset },
    });
}

export function fetchMessages(dialogId, offset) {
    return request({
        url: '/api/messages/chunk',
        params: { dialogId, offset },
    });
}

export function deleteMessages(ids) {
    return request({
        url: '/api/messages/delete',
        method: 'post',
        data: { ids: ids },
    });
}

export function sendMessage(dialogId, text) {
    return request({
        url: '/api/messages/send',
        method: 'post',
        data: { dialogId: dialogId, text: text },
    });
}