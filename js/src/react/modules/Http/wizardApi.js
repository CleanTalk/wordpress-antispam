import {sendAjaxRequestJson} from './Ajax';

/**
 * Request an access key for the signup wizard.
 *
 * @param {string} email Administrator email submitted with the request.
 * @param {number|string} timezone Administrator's timezone offset.
 * @return {Promise<{success: boolean, msg?: string, error_link?: {url: ?string, text: ?string}, getTemplates?: string}>} Request status and optional error or template details.
 */
export async function getKeyAuto(email, timezone) {
    return sendAjaxRequestJson({
        action: 'apbct_get_key_auto',
        email,
        ct_admin_timezone: timezone,
    });
}

/**
 * @param {string} apiKey
 * @return {Promise<{success: boolean, msg?: string}>}
 */
export async function saveAccessKey(apiKey) {
    return sendAjaxRequestJson({
        action: 'apbct_save_key',
        apiKey,
    });
}
