import {storeParams, ctSetAltCookies} from '../functions/storeParams';
import {apbctLocalStorage} from '../utils/apbctLocalStorage';

export const PARAM_NAME = 'ct_bot_detector_event_token';

/**
 * The Bot-Detector generates the event token asynchronously and may refresh it, so every new token is stored.
 */
export function initBotDetectorEventToken() {
    if (!+ctPublic.bot_detector_enabled) {
        return;
    }

    setTimeout(attachEventTokenToWoocommerceAddToCart, 1000);

    let lastStoredEventToken = null;
    window.addEventListener('botDetectorEventTokenUpdated', (event) => {
        const eventToken = event.detail?.eventToken;
        if (!eventToken || eventToken === lastStoredEventToken) {
            return;
        }
        lastStoredEventToken = eventToken;
        storeParams([[PARAM_NAME, eventToken]]);

        // In the alternative mode storeParams sends the force flag itself
        // @ToDo remove this block after force_alt_cookies removed
        if (
            ctPublicFunctions.data__cookies_type !== 'alternative' &&
            typeof ctPublic.force_alt_cookies !== 'undefined' && ctPublic.force_alt_cookies
        ) {
            ctSetAltCookies({[PARAM_NAME]: eventToken}, {forceAltCookies: true});
        }
    });
}

/**
 * WooCommerce add-to-cart links are plain GET requests, so the token is appended to the href on click.
 */
function attachEventTokenToWoocommerceAddToCart() {
    if (ctPublic.wc_ajax_add_to_cart) {
        return;
    }

    document.querySelectorAll('a.add_to_cart_button:not(.product_type_variable):not(.wc-interactive)')
        .forEach((el) => {
            el.addEventListener('click', () => {
                const eventToken = apbctLocalStorage.get('bot_detector_event_token');
                if (!eventToken) {
                    return;
                }
                const href = el.getAttribute('href');
                const separator = href.indexOf('?') === -1 ? '?' : '&';
                el.setAttribute('href', href + separator + 'ct_bot_detector_event_token=' + eventToken);
            });
        });
}
