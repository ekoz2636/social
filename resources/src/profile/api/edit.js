import { request } from "../../common/api";

export function saveEdit(formData) {
    return request({
        data: formData,
        url: '/api/profile/edit/save',
        method: 'POST',
        headers: {
            'Content-Type': 'multipart/form-data',
        },
    });
}