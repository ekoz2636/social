import axios from 'axios';
import { sessionMessageHandler } from "./../helpers/error-handler";

export function request(config, options = {}) {
    config.method = (config.method !== undefined) ? config.method : 'get';

    return axios(config)
        .then(response => {
            return Promise.resolve(response.data);
        })
        .catch(error => {
            sessionMessageHandler(error.response);

            return Promise.reject(error.response);
        });
}