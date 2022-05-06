import { request } from "../../common/api";

export function settingsSave(formData) {
    return request({
        data: formData,
        url: '/api/profile/settings/save',
        method: 'POST',
    });
}

export function changePassword(formData) {
    return request({
        data: formData,
        url: '/api/profile/settings/change-password',
        method: 'POST',
    });
}