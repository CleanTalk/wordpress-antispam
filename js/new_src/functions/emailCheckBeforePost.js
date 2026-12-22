import {ctSetCookie, storeParams} from './storeParams';
import {sendAJAX, sendREST} from './ajaxHandlers';

const checkedEmails = {};
const checkingEmails = new Set();

export function startEmailCheckBeforePost() {
    storeParams([['ct_checked_emails', '0']]);
    document.querySelectorAll('input[type = "email"], #email').forEach((elem) => {
        elem.addEventListener('blur', checkEmail);
    });
}

/**
 * @param {Event} e
 */
function checkEmail(e) {
    const currentEmail = e.target.value;

    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(currentEmail)) {
        return;
    }

    if (!currentEmail || currentEmail in checkedEmails || checkingEmails.has(currentEmail)) {
        return;
    }

    const onErrorCallback = () => checkingEmails.delete(currentEmail);
    const callback = function(result) {
        checkingEmails.delete(currentEmail);
        if (result.result) {
            checkedEmails[currentEmail] = {
                'result': result.result,
                'timestamp': Date.now() / 1000 | 0,
            };
            ctSetCookie('ct_checked_emails', JSON.stringify(checkedEmails));
        }
    };

    if (ctPublicFunctions.data__ajax_type === 'rest') {
        checkingEmails.add(currentEmail);
        sendREST(
            'check_email_before_post',
            {
                method: 'POST',
                data: {'email': currentEmail},
                onErrorCallback: onErrorCallback,
                callback: callback,
            },
        );
    } else if (ctPublicFunctions.data__ajax_type === 'admin_ajax') {
        checkingEmails.add(currentEmail);
        sendAJAX(
            {
                action: 'apbct_email_check_before_post',
                email: currentEmail,
            },
            {
                onErrorCallback: onErrorCallback,
                callback: callback,
            },
        );
    }
}
