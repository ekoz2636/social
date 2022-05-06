import { request } from "../../common/api";

export function fetchDialogs(offset) {
    return request({
        url: '/api/dialogs/chunk',
        params: { offset },
    });
}

export function deleteDialog(id) {
    return request({
        url: '/api/dialogs/delete',
        method: 'post',
        data: {id: id},
    });
}

export function restoreDialog(id) {
    return request({
        url: '/api/dialogs/restore',
        method: 'post',
        data: {id: id},
    });
}