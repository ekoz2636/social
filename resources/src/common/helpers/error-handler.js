import sessionMessages from '../../common/store/modules/sessionMessages/index';

export function sessionMessageHandler(response) {
    const errors = extractMessages(response);
    errors.forEach(error => sessionMessages.mutations.addError(sessionMessages.state, error));
}

function extractMessages (response) {
    let errors = [];
    if (response.status === 422) {
        for (let field in response.data.errors) {
            errors.push(...response.data.errors[field]);
        }
    } else if (response.status >= 400 && response.status < 500) {
        errors.push(response.data.message);
    } else {
        errors.push('An error occurred while saving your profile. Please, reload the page and try again later.');
    }

    return errors;
}