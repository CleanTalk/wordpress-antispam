/**
 * Class for event token transport
 */
class ApbctEventTokenTransport {
    /**
     * Attach event token to multipage Gravity Forms
     * @return {void}
     */
    attachEventTokenToMultipageGravityForms() {
        document.addEventListener('gform_page_loaded', function() {
            if (
                typeof ctPublic.force_alt_cookies === 'undefined' ||
                (ctPublic.force_alt_cookies !== 'undefined' && !ctPublic.force_alt_cookies)
            ) {
                // @ToDo need to be refactored? maybe just ctNoCookieAttachHiddenFieldsToForms(); need calling here?
                // @ToDo function `setEventTokenField`, `botDetectorLocalStorage`
                // are never defined, this condition is everytime false
                if (typeof setEventTokenField === 'function' && typeof botDetectorLocalStorage === 'function') {
                    setEventTokenField(botDetectorLocalStorage.get('bot_detector_event_token'));
                }
            }
        });
    }

    /**
     * Attach event token to WooCommerce get request add to cart
     * @return {void}
     */
    attachEventTokenToWoocommerceGetRequestAddToCart() {
        if ( ! ctPublic.wc_ajax_add_to_cart ) {
            // 1) Collect all links with add_to_cart_button class
            document.querySelectorAll('a.add_to_cart_button:not(.product_type_variable):not(.wc-interactive)')
                .forEach((el) => {
                    el.addEventListener('click', function(e) {
                        let href = el.getAttribute('href');
                        // 2) Add to href attribute additional parameter
                        // ct_bot_detector_event_token gathered from apbctLocalStorage
                        let eventToken = apbctLocalStorage.get('bot_detector_event_token');
                        if ( eventToken ) {
                            if ( href.indexOf('?') === -1 ) {
                                href += '?';
                            } else {
                                href += '&';
                            }
                            href += 'ct_bot_detector_event_token=' + eventToken;
                            el.setAttribute('href', href);
                        }
                    });
                });
        }
    }

    /**
     * Restart event_token attachment if some forms load after document ready.
     * @return {void}
     */
    restartBotDetectorEventTokenAttach() {
        // List there any new conditions, right now it works only for LatePoint forms.
        // Probably, we can remove this condition at all, because setEventTokenField()
        // checks all the forms without the field
        const doAttach = (
            document.getElementsByClassName('latepoint-form').length > 0 ||
            document.getElementsByClassName('mec-booking-form-container').length > 0 ||
            document.getElementById('login-form-popup') !== null
        );

        try {
            if ( doAttach ) {
                // get token from LS
                const token = apbctLocalStorage.get('bot_detector_event_token');
                if (typeof setEventTokenField === 'function' && token !== undefined && token.length === 64) {
                    setEventTokenField(token);
                }
                // probably there we could use a new botDetectorInit if token is not found
            }
        } catch (e) {
            console.log(e.toString());
        }
    }
}

/**
 * Class for attaching data
 */
class ApbctAttachData {
    /**
     * Attach hidden fields to forms
     * @param {bool} gatheringLoaded
     * @return {void}
     */
    attachHiddenFieldsToForms(gatheringLoaded) {
        if (typeof ctPublic.force_alt_cookies == 'undefined' ||
            (ctPublic.force_alt_cookies !== 'undefined' && !ctPublic.force_alt_cookies)
        ) {
            if (!+ctPublic.bot_detector_enabled || gatheringLoaded) {
                ctNoCookieAttachHiddenFieldsToForms();
                document.addEventListener('gform_page_loaded', ctNoCookieAttachHiddenFieldsToForms);
            }
        }
    }

    /**
     * Attach visible fields to form
     * @param {HTMLFormElement} form
     * @param {number} index
     * @return {void}
     */
    attachVisibleFieldsToForm(form, index) {
        let hiddenInput = document.createElement( 'input');
        hiddenInput.setAttribute( 'type', 'hidden' );
        hiddenInput.setAttribute( 'id', 'apbct_visible_fields_' + index );
        hiddenInput.setAttribute( 'name', 'apbct_visible_fields');
        let visibleFieldsToInput = {};
        visibleFieldsToInput[0] = this.collectVisibleFields(form);
        hiddenInput.value = btoa(unescape(encodeURIComponent(JSON.stringify(visibleFieldsToInput))));
        form.append( hiddenInput );
    }

    /**
     * Attach visible fields during submit
     * @param {Event} event
     * @param {HTMLFormElement} form
     * @return {void}
     */
    attachVisibleFieldsDuringSubmit(event, form) {
        if ( ctPublic.data__cookies_type !== 'native' && typeof event.target.ctFormIndex !== 'undefined' ) {
            this.setVisibleFieldsCookie(this.collectVisibleFields(form), event.target.ctFormIndex);
        }
    }

    /**
     * Construct hidden field for no cookie
     * @param {string} type
     * @return {HTMLInputElement}
     */
    constructNoCookieHiddenField(type) {
        let inputType = 'hidden';
        if (type === 'submit') {
            inputType = 'submit';
        }
        let field = '';

        let noCookieData = getCleanTalkStorageDataArray();
        noCookieData = JSON.stringify(noCookieData);
        noCookieData = '_ct_no_cookie_data_' + btoa(unescape(encodeURIComponent(noCookieData)));
        field = document.createElement('input');
        field.setAttribute('name', 'ct_no_cookie_hidden_field');
        field.setAttribute('value', noCookieData);
        field.setAttribute('type', inputType);
        field.classList.add('apbct_special_field');
        field.classList.add('ct_no_cookie_hidden_field');
        return field;
    }

    /**
     * Attach no cookie during submit
     * @param {Event} event
     * @return {void}
     */
    attachNoCookieDuringSubmit(event) {
        if (ctPublic.data__cookies_type === 'none' && event.target &&
            event.target.action && event.target.action.toString().indexOf('mailpoet_subscription_form') !== -1
        ) {
            window.XMLHttpRequest.prototype.send = function(data) {
                if (!+ctPublic.bot_detector_enabled) {
                    const noCookieData = 'data%5Bct_no_cookie_hidden_field%5D=' + getNoCookieData() + '&';
                    defaultSend.call(this, noCookieData + data);
                } else {
                    const eventToken = new ApbctHandler().toolGetEventToken();
                    if (eventToken) {
                        const noCookieData = 'data%5Bct_no_cookie_hidden_field%5D=' + getNoCookieData() + '&';
                        const eventTokenData = 'data%5Bct_bot_detector_event_token%5D=' + eventToken + '&';
                        defaultSend.call(this, noCookieData + eventTokenData + data);
                    }
                }
                setTimeout(() => {
                    window.XMLHttpRequest.prototype.send = defaultSend;
                }, 0);
            };
        }
    }

    /**
     * Set visible fields cookie
     * @param {object} visibleFieldsCollection
     * @param {number} formId
     * @return {void}
     */
    setVisibleFieldsCookie( visibleFieldsCollection, formId ) {
        let collection = typeof visibleFieldsCollection === 'object' && visibleFieldsCollection !== null ?
            visibleFieldsCollection : {};

        if ( ctPublic.data__cookies_type === 'native' ) {
            // eslint-disable-next-line guard-for-in
            for ( let i in collection ) {
                if ( i > 10 ) {
                    // Do not generate more than 10 cookies
                    return;
                }
                let collectionIndex = formId !== undefined ? formId : i;
                ctSetCookie('apbct_visible_fields_' + collectionIndex, JSON.stringify( collection[i] ) );
            }
        } else {
            ctSetCookie('apbct_visible_fields', JSON.stringify( collection ) );
        }
    }

    /**
     * Collect visible fields
     * @param {HTMLFormElement} form
     * @return {object}
     */
    collectVisibleFields( form ) {
        // Get only fields
        let inputs = [];
        let inputsVisible = '';
        let inputsVisibleCount = 0;
        let inputsInvisible = '';
        let inputsInvisibleCount = 0;
        let inputsWithDuplicateNames = [];

        for (let key in form.elements) {
            if (!isNaN(+key)) {
                inputs[key] = form.elements[key];
            }
        }

        // Filter fields
        inputs = inputs.filter(function(elem) {
            // Filter already added fields
            if ( inputsWithDuplicateNames.indexOf( elem.getAttribute('name') ) !== -1 ) {
                return false;
            }
            // Filter inputs with same names for type == radio
            if ( -1 !== ['radio', 'checkbox'].indexOf( elem.getAttribute('type') )) {
                inputsWithDuplicateNames.push( elem.getAttribute('name') );
                return false;
            }
            return true;
        });

        // Batch all style computations to avoid forced layouts
        const styleChecks = inputs.map(function(elem) {
            // Unnecessary fields
            if (
                elem.getAttribute('type') === 'submit' || // type == submit
                elem.getAttribute('name') === null ||
                elem.getAttribute('name') === 'ct_checkjs'
            ) {
                return {elem: elem, skip: true};
            }

            // Check for hidden type first (no layout required)
            if (elem.getAttribute('type') === 'hidden') {
                return {elem: elem, isVisible: false, isWpEditor: elem.classList.contains('wp-editor-area')};
            }

            // Batch getComputedStyle calls to avoid multiple layout thrashing
            const computedStyle = getComputedStyle(elem);
            const isHidden = computedStyle.display === 'none' ||
                           computedStyle.visibility === 'hidden' ||
                           computedStyle.opacity === '0';

            return {
                elem: elem,
                isVisible: !isHidden,
                isWpEditor: elem.classList.contains('wp-editor-area'),
            };
        });

        // Process the results
        styleChecks.forEach(function(check) {
            if (check.skip) {
                return;
            }

            if (!check.isVisible) {
                if (check.isWpEditor) {
                    inputsVisible += ' ' + check.elem.getAttribute('name');
                    inputsVisibleCount++;
                } else {
                    inputsInvisible += ' ' + check.elem.getAttribute('name');
                    inputsInvisibleCount++;
                }
            } else {
                inputsVisible += ' ' + check.elem.getAttribute('name');
                inputsVisibleCount++;
            }
        });

        inputsInvisible = inputsInvisible.trim();
        inputsVisible = inputsVisible.trim();

        return {
            visible_fields: inputsVisible,
            visible_fields_count: inputsVisibleCount,
            invisible_fields: inputsInvisible,
            invisible_fields_count: inputsInvisibleCount,
        };
    }
}

/**
 * Class for handling
 */
class ApbctHandler {
    /**
     * Exclude form from handling
     * @param {HTMLFormElement} form
     * @return {boolean}
     */
    excludeForm(form) {
        if (this.checkHiddenFieldsExclusions(form, 'visible_fields')) {
            return true;
        }

        if (form.querySelector('input[name="wspsc_add_cart_submit"]') ||
            form.querySelector('input[name="option"][value="com_vikrentcar"]') ||
            form.querySelector('input[name="option"][value="com_vikbooking"]')
        ) {
            return true;
        }

        if (form.elements.apbct_visible_fields !== undefined &&
            form.elements.apbct_visible_fields.length > 0
        ) {
            return true;
        }

        return false;
    }

    /**
     * Check if the form should be skipped from hidden field attach.
     * Return exclusion description if it is found, false otherwise.
     * @param {object} form Form dom object.
     * @param {string} hiddenFieldType Type of hidden field that needs to be checked.
     * Possible values: 'no_cookie'|'visible_fields'.
     * @return {boolean}
     */
    checkHiddenFieldsExclusions(form, hiddenFieldType) {
        const formAction = typeof(form.action) == 'string' ? form.action : '';
        // Ajax Search Lite
        if (Boolean(form.querySelector('fieldset.asl_sett_scroll'))) {
            return true;
        }
        // Super WooCommerce Product Filter
        if (form.classList.contains('swpf-instant-filtering')) {
            return true;
        }
        // PayU 3-rd party service forms
        if (formAction.indexOf('secure.payu.com') !== -1 ) {
            return true;
        }

        if (formAction.indexOf('hsforms') !== -1 ) {
            return true;
        }

        if (formAction.indexOf('secureinternetbank.com') !== -1 ) {
            return true;
        }

        if (typeof (hiddenFieldType) === 'string' &&
            ['visible_fields', 'no_cookie'].indexOf(hiddenFieldType) !== -1) {
            const exclusions = this.getHiddenFieldExclusionsType(form);
            return exclusions[hiddenFieldType] === 1;
        }

        return false;
    }

    /**
     * Get type of the field should be excluded. Return exclusion signs via object.
     * @param {object} form Form dom object.
     * @return {object} {'no_cookie': 1|0, 'visible_fields': 1|0}
     */
    getHiddenFieldExclusionsType(form) {
        // visible fields
        let result = {'no_cookie': 0, 'visible_fields': 0};
        if (
            +ctPublic.data__visible_fields_required === 0 ||
            (form.method.toString().toLowerCase() === 'get' &&
            form.querySelectorAll('.nf-form-content').length === 0 &&
            form.id !== 'twt_cc_signup') ||
            form.classList.contains('slp_search_form') || // StoreLocatorPlus form
            form.parentElement.classList.contains('mec-booking') ||
            form.action.toString().indexOf('activehosted.com') !== -1 || // Active Campaign
            (form.id && form.id === 'caspioform') || // Caspio Form
            (form.classList && form.classList.contains('tinkoffPayRow')) || // TinkoffPayForm
            (form.classList && form.classList.contains('give-form')) || // GiveWP
            (form.id && form.id === 'ult-forgot-password-form') || // ult forgot password
            (form.id && form.id.toString().indexOf('calculatedfields') !== -1) || // CalculatedFieldsForm
            (form.id && form.id.toString().indexOf('sac-form') !== -1) || // Simple Ajax Chat
            (form.id &&
                form.id.toString().indexOf('cp_tslotsbooking_pform') !== -1) || // WP Time Slots Booking Form
            (form.name &&
                form.name.toString().indexOf('cp_tslotsbooking_pform') !== -1) || // WP Time Slots Booking Form
            form.action.toString() === 'https://epayment.epymtservice.com/epay.jhtml' || // Custom form
            (form.name && form.name.toString().indexOf('tribe-bar-form') !== -1) || // The Events Calendar
            (form.id && form.id === 'ihf-login-form') || // Optima Express login
            (form.id &&
                form.id === 'subscriberForm' &&
                form.action.toString().indexOf('actionType=update') !== -1) || // Optima Express update
            (form.id && form.id === 'ihf-main-search-form') || // Optima Express search
            (form.id && form.id === 'frmCalc') || // nobletitle-calc
            form.action.toString().indexOf('property-organizer-delete-saved-search-submit') !== -1 ||
            form.querySelector('a[name="login"]') !== null // digimember login form
        ) {
            result.visible_fields = 1;
        }

        // ajax search pro exclusion
        let ncFieldExclusionsSign = form.parentNode;
        if (
            ncFieldExclusionsSign && ncFieldExclusionsSign.classList.contains('proinput') ||
            (form.name === 'options' && form.classList.contains('asp-fss-flex'))
        ) {
            result.no_cookie = 1;
        }

        // woocommerce login form
        if (
            form && form.classList.contains('woocommerce-form-login')
        ) {
            result.visible_fields = 1;
            result.no_cookie = 1;
        }

        // WordPress login form (wp-login.php is excluded from spam check in PHP)
        if (
            (form.id && form.id === 'loginform') ||
            form.action.toString().indexOf('wp-login.php') !== -1
        ) {
            result.visible_fields = 1;
            result.no_cookie = 1;
        }

        return result;
    }

    /**
     * Exclude form from prevCallExclude
     * @param {object} form
     * @return {boolean}
     */
    prevCallExclude(form) {
        if (form.classList.contains('hb-booking-search-form')) {
            return true;
        }

        return false;
    }

    /**
     * Forms with an inline onsubmit whose returned value controls the submit.
     * A deferred call loses that value and lets the form submit natively.
     * @param {object} form
     * @return {boolean}
     */
    prevCallSyncRequired(form) {
        if (form.classList === undefined) {
            return false;
        }

        // Pagelayer contact form: onsubmit="return pagelayer_contact_submit(this, event)"
        return form.classList.contains('pagelayer-contact-form');
    }

    /**
     * Catch main
     * @param {object} form
     * @param {number} index
     * @return {void}
     */
    catchMain(form, index) {
        // Third-party plugins may re-fire DOMContentLoaded. Double wrapping makes onsubmit_prev recursive.
        if (form.apbctCatchMainAttached) {
            return;
        }
        form.apbctCatchMainAttached = true;

        form.onsubmit_prev = form.onsubmit;
        form.ctFormIndex = index;

        const handler = this;

        form.onsubmit = function(event) {
            new ApbctAttachData().attachVisibleFieldsDuringSubmit(event, form);

            if (event.target.onsubmit_prev instanceof Function && !handler.prevCallExclude(event.target)) {
                if (event.target.classList !== undefined && event.target.classList.contains('brave_form_form')) {
                    event.preventDefault();
                }
                if (handler.prevCallSyncRequired(event.target)) {
                    return event.target.onsubmit_prev.call(event.target, event);
                }
                setTimeout(function() {
                    event.target.onsubmit_prev.call(event.target, event);
                }, 0);
            }
        };
    }

    /**
     * Cron forms handler
     * @param {number} cronStartTimeout
     * @return {void}
     */
    cronFormsHandler(cronStartTimeout = 2000) {
        setTimeout(function() {
            setInterval(function() {
                if (!+ctPublic.bot_detector_enabled && typeof ApbctGatheringData !== 'undefined') {
                    new ApbctGatheringData().restartFieldsListening();
                }
                new ApbctEventTokenTransport().restartBotDetectorEventTokenAttach();
            }, 2000);
        }, cronStartTimeout);
    }

    /**
     * Detect forms that need to be handled via alternative cookies
     * @return {void}
     */
    detectForcedAltCookiesForms() {
        let jetpackCommentsForm = document.querySelectorAll('iframe[name="jetpack_remote_comment"]').length > 0;
        ctPublic.force_alt_cookies = jetpackCommentsForm;

        /**
         * DO NOT ADD ANY NEW INTEGRATION IN THIS FLOW
         */

        setTimeout(function() {
            if (!ctPublic.force_alt_cookies) {
                const bookingPress =
                    (
                        document.querySelectorAll('main[id^="bookingpress_booking_form"]').length > 0 ||
                        document.querySelectorAll('.bpa-frontend-main-container').length > 0
                    );
                ctPublic.force_alt_cookies = bookingPress;
            }
        }, 1000);
    }

    /**
     * Identify serialized ARMember registration forms, excluding login and profile forms.
     * @param {string|object|null} body
     * @return {boolean}
     */
    isArmMemberRegistrationRequest(body) {
        if (typeof body !== 'string') {
            return false;
        }

        const data = new URLSearchParams(body);
        if (
            !['arm_shortcode_form_ajax_action', 'arm_membership_setup_form_ajax_action']
                .includes(data.get('action')) ||
            !data.has('user_email') ||
            !data.has('arm_form_id')
        ) {
            return false;
        }

        return Array.from(document.querySelectorAll('form[name="arm_form"] input[name="arm_form_id"]'))
            .some((field) => field.value === data.get('arm_form_id'));
    }

    /**
     * Insert event_token and no_cookies_data to some ajax request
     * @return {void}
     */
    catchXmlHttpRequest() {
        if (
            document.querySelector('div.wfu_container') !== null ||
            document.querySelector('#newAppointmentForm') !== null ||
            document.querySelector('.booked-calendar-shortcode-wrap') !== null ||
            document.querySelector('.et_pb_newsletter_form') !== null ||
            document.querySelector('form.mailpoet_form') !== null ||
            (
                // Back In Stock Notifier for WooCommerce | WooCommerce Waitlist Pro
                document.body.classList.contains('single-product') &&
                typeof cwginstock !== 'undefined'
            ) ||
            document.querySelector('div.fluent_booking_wrap') !== null || // Fluent Booking Pro
            document.querySelector('div.fcal_calendar_slot_wrap ') !== null || // Fluent Booking / Calendar Pro
            document.querySelectorAll('script[id*="smart-forms"]').length > 0 ||
            document.querySelector('form[name="arm_form"] input[name="arm_form_id"]') !== null ||
            document.querySelector('script[id="arm_common_js-js"]') !== null ||
            document.querySelector('[id^="amelia-app-booking"], .amelia-frontend, .amelia-v2-booking') !== null
        ) {
            const originalOpen = XMLHttpRequest.prototype.open;
            XMLHttpRequest.prototype.open = function(method, url, ...rest) {
                try {
                    this._apbctAjaxCallUrl = typeof url === 'string' ? url : '';
                } catch (e) {
                    // ignore
                }
                return originalOpen.call(this, method, url, ...rest);
            };

            const originalSend = XMLHttpRequest.prototype.send;
            XMLHttpRequest.prototype.send = function(body) {
                const isArmMemberRegistrationRequest = new ApbctHandler().isArmMemberRegistrationRequest(body);
                let isNeedToAddCleantalkDataCheckString = body && typeof body === 'string' &&
                    (
                        isArmMemberRegistrationRequest ||
                        body.indexOf('action=wfu_ajax_action_ask_server') !== -1 ||
                        body.indexOf('action=booked_add_appt') !== -1 ||
                        body.indexOf('action=cwginstock_product_subscribe') !== -1 ||
                        body.indexOf('action=et_pb_submit_subscribe_form') !== -1 ||
                        body.indexOf('rednao_smart_forms_save_form_values') !== -1 ||
                        (
                            body.indexOf('action=mailpoet') !== -1 &&
                            body.indexOf('method=subscribe') !== -1
                        )
                    );
                const isDiviNewsletterRequest = body && typeof body === 'string' &&
                    body.indexOf('action=et_pb_submit_subscribe_form') !== -1;
                const isSmartFormsRequest = body && typeof body === 'string' &&
                    body.indexOf('rednao_smart_forms_save_form_values') !== -1;

                let isNeedToAddCleantalkDataCheckFormData = body && typeof body === 'object' &&
                    body instanceof FormData &&
                    (
                        body.has('action') && body.get('action') === 'fluent_cal_schedule_meeting'
                    );

                let isNeedToAddCleantalkDataCheckJsonData = body && typeof body === 'string' &&
                    (
                        // For Amelia booking integration
                        typeof this._apbctAjaxCallUrl === 'string' &&
                        this._apbctAjaxCallUrl.indexOf('action=wpamelia_api') !== -1
                    );

                if (isNeedToAddCleantalkDataCheckString) {
                    let addidionalCleantalkData = '';
                    const useUnwrappedCleantalkKeys =
                        isDiviNewsletterRequest || isSmartFormsRequest || isArmMemberRegistrationRequest;
                    const noCookieDataKey = useUnwrappedCleantalkKeys ?
                        'ct_no_cookie_hidden_field' :
                        'data%5Bct_no_cookie_hidden_field%5D';
                    const eventTokenKey = useUnwrappedCleantalkKeys ?
                        'ct_bot_detector_event_token' :
                        'data%5Bct_bot_detector_event_token%5D';
                    const browserStateKey = useUnwrappedCleantalkKeys ?
                        'apbct_browser_state' :
                        'data%5Bapbct_browser_state%5D';

                    if (!(
                        +ctPublic.bot_detector_enabled &&
                        apbctLocalStorage.get('bot_detector_event_token')
                    )) {
                        let noCookieData = getNoCookieData();
                        const hasNoCookieField =
                            body.indexOf('ct_no_cookie_hidden_field=') !== -1 ||
                            body.indexOf('data%5Bct_no_cookie_hidden_field%5D=') !== -1;
                        if (!hasNoCookieField) {
                            addidionalCleantalkData += '&' + noCookieDataKey + '=' + noCookieData;
                        }
                    } else {
                        const eventToken = new ApbctHandler().toolGetEventToken();
                        if (eventToken) {
                            const hasEventToken =
                                body.indexOf('ct_bot_detector_event_token=') !== -1 ||
                                body.indexOf('data%5Bct_bot_detector_event_token%5D=') !== -1;
                            if (!hasEventToken) {
                                addidionalCleantalkData += '&' + eventTokenKey + '=' + eventToken;
                            }
                        }
                    }

                    const browserState = apbctGetBrowserStatePair();
                    if (browserState && body.indexOf('apbct_browser_state') === -1) {
                        addidionalCleantalkData += '&' + browserStateKey + '=' +
                            encodeURIComponent(browserState.value);
                    }

                    body += addidionalCleantalkData;
                }

                if (isNeedToAddCleantalkDataCheckFormData) {
                    if (!(
                        +ctPublic.bot_detector_enabled &&
                        apbctLocalStorage.get('bot_detector_event_token')
                    )) {
                        let noCookieData = getNoCookieData();
                        body.append('ct_no_cookie_hidden_field', noCookieData);
                    } else {
                        const eventToken = new ApbctHandler().toolGetEventToken();
                        if (eventToken) {
                            body.append('ct_bot_detector_event_token', eventToken);
                        }
                    }

                    const browserState = apbctGetBrowserStatePair();
                    if (browserState && !body.has(browserState.key)) {
                        body.append(browserState.key, browserState.value);
                    }
                }

                if (isNeedToAddCleantalkDataCheckJsonData) {
                    if (!(
                        +ctPublic.bot_detector_enabled &&
                        apbctLocalStorage.get('bot_detector_event_token')
                    )) {
                        let noCookieData = getNoCookieData();
                        try {
                            const bodyObj = JSON.parse(body);
                            if (
                                bodyObj && typeof bodyObj === 'object' &&
                                !Object.prototype.hasOwnProperty.call(bodyObj, 'ct_no_cookie_hidden_field')
                            ) {
                                bodyObj.ct_no_cookie_hidden_field = noCookieData;
                                body = JSON.stringify(bodyObj);
                            }
                        } catch (e) {
                            // body is not JSON — leave as is
                        }
                    } else {
                        const eventToken = new ApbctHandler().toolGetEventToken();
                        if (eventToken) {
                            try {
                                const bodyObj = JSON.parse(body);
                                if (
                                    bodyObj && typeof bodyObj === 'object' &&
                                    !Object.prototype.hasOwnProperty.call(bodyObj, 'ct_bot_detector_event_token')
                                ) {
                                    bodyObj.ct_bot_detector_event_token = eventToken;
                                    body = JSON.stringify(bodyObj);
                                }
                            } catch (e) {
                                // body is not JSON — leave as is
                            }
                        }
                    }

                    const browserState = apbctGetBrowserStatePair();
                    if (browserState) {
                        try {
                            const bodyObj = JSON.parse(body);
                            if (
                                bodyObj && typeof bodyObj === 'object' &&
                                !Object.prototype.hasOwnProperty.call(bodyObj, browserState.key)
                            ) {
                                bodyObj[browserState.key] = browserState.value;
                                body = JSON.stringify(bodyObj);
                            }
                        } catch (e) {
                            // body is not JSON — leave as is
                        }
                    }
                }

                return originalSend.apply(this, [body]);
            };
        }
    }

    /**
     * Catch Iframe fetch request
     * @return {void}
     */
    catchIframeFetchRequest() {
        setTimeout(function() {
            try {
                // Give next gen iframe
                const foundIframe = Array.from(document.querySelectorAll('iframe')).find(
                    (iframe) => iframe.src?.includes('givewp-route'),
                );

                if (!foundIframe) {
                    return;
                }

                // Cross origin access check
                let contentWindow;
                try {
                    contentWindow = foundIframe.contentWindow;
                    if (!contentWindow || !contentWindow.fetch) {
                        return;
                    }
                } catch (securityError) {
                    // access denied
                    return;
                }

                // Save original iframe fetch
                const originalIframeFetch = contentWindow.fetch;

                // Intercept and add fields to body
                contentWindow.fetch = async function(...args) {
                    try {
                        // is body and boddy has append func
                        if (args && args[1] && args[1].body) {
                            if (
                                args[1].body instanceof FormData || (typeof args[1].body.append === 'function')
                            ) {
                                if (
                                    +ctPublic.bot_detector_enabled &&
                                    apbctLocalStorage.get('bot_detector_event_token')
                                ) {
                                    args[1].body.append(
                                        'ct_bot_detector_event_token',
                                        apbctLocalStorage.get('bot_detector_event_token'),
                                    );
                                } else {
                                    args[1].body.append('ct_no_cookie_hidden_field', getNoCookieData());
                                }

                                const browserState = apbctGetBrowserStatePair();
                                if (browserState) {
                                    args[1].body.append(browserState.key, browserState.value);
                                }
                            }
                        }
                    } catch (e) {
                        // do nothing due fields add error
                    }

                    // run origin fetch
                    return originalIframeFetch.apply(contentWindow, args);
                };
            } catch (error) {
                // do nothing on unexpected error
            }
        }, 1000);
    }

    /**
     * Attach visibility using the field paths in Elementor's serialized request.
     * @param {FormData} body
     * @return {void}
     */
    attachElementorAtomicVisibleFields(body) {
        if (!+ctPublic.data__visible_fields_required || body.has('apbct_visible_fields')) {
            return;
        }

        const formId = body.get('form_id');
        const postId = body.get('post_id');
        const forms = [...document.querySelectorAll('form[data-element_type="e-form"][data-id]')].filter((form) => {
            const documentId = form.closest('[data-elementor-id]')?.dataset.elementorId;
            return form.dataset.id === formId && (!documentId || documentId === postId);
        });
        if (forms.length !== 1) {
            return;
        }

        const fieldSelector = 'input[data-interaction-id], textarea[data-interaction-id], select[data-interaction-id]';
        const controls = new Map([...forms[0].querySelectorAll(fieldSelector)]
            .map((field) => [field.dataset.interactionId, field]));
        const visible = new Set();
        const invisible = new Set();
        for (const key of body.keys()) {
            const match = /^(form_fields\[\d+\])\[value\](?:\[\d+\])?$/.exec(key);
            const field = match && controls.get(body.get(match[1] + '[id]'));
            if (field) {
                const fields = this.isElementorAtomicFieldVisible(field) ? visible : invisible;
                fields.add(key);
            }
        }

        if (visible.size || invisible.size) {
            const fields = [{
                visible_fields: [...visible].join(' '),
                visible_fields_count: visible.size,
                invisible_fields: [...invisible].join(' '),
                invisible_fields_count: invisible.size,
            }];
            body.append('apbct_visible_fields', btoa(JSON.stringify(fields)));
        }
    }

    /**
     * Elementor permits fields hidden by a parent, including transparent wrappers.
     * @param {HTMLElement} field
     * @return {boolean}
     */
    isElementorAtomicFieldVisible(field) {
        if (field.type === 'hidden' || !field.getClientRects().length || field.closest('[aria-hidden="true"]')) {
            return false;
        }
        if (typeof field.checkVisibility === 'function') {
            return field.checkVisibility({checkOpacity: true, checkVisibilityCSS: true});
        }
        if (getComputedStyle(field).visibility === 'hidden') {
            return false;
        }
        for (let element = field; element; element = element.parentElement) {
            if (getComputedStyle(element).opacity === '0') {
                return false;
            }
        }
        return true;
    }

    /**
     * Catch fetch request
     * @return {void}
     */
    catchFetchRequest() {
        const handler = this;
        const fetchProxyProtection = new ApbctFetchProxyProtection();
        let preventOriginalFetch = false;

        // Flag to prevent recursive calls
        let isInternalCall = false;

        // Save original fetch in closure
        const originalFetch = window.fetch;

        /**
         * Select key/value pair depending on botDetectorEnabled flag
         * @param {bool} botDetectorEnabled
         * @return {{key: string, value: string}|false} False on empty gained data.
         */
        const selectFieldsData = function(botDetectorEnabled) {
            const result = {
                'key': null,
                'value': null,
            };
            if (botDetectorEnabled) {
                result.key = 'ct_bot_detector_event_token';
                result.value = apbctLocalStorage.get('bot_detector_event_token');
            } else {
                result.key = 'ct_no_cookie_hidden_field';
                result.value = getNoCookieData();
            }
            return result.key && result.value ? result : false;
        };

        /**
         * Attach fields to fetch request body
         * @param {string|FormData} body Fetch request data body.
         * @param {object|bool} fieldPair Key value to inject.
         * @return {string|FormData} Modified body.
         */
        const attachFieldsToBody = function(body, fieldPair = false) {
            const fieldPairs = [fieldPair, apbctGetBrowserStatePair()];

            for (const pair of fieldPairs) {
                body = attachFieldPairToBody(body, pair);
            }

            return body;
        };

        /**
         * Attach a single key/value pair to fetch request body
         * @param {string|FormData} body Fetch request data body.
         * @param {object|bool} fieldPair Key value to inject.
         * @return {string|FormData} Modified body.
         */
        const attachFieldPairToBody = function(body, fieldPair = false) {
            if (fieldPair) {
                if (body instanceof FormData || typeof body.append === 'function') {
                    body.append(fieldPair.key, fieldPair.value);
                } else {
                    try {
                        let bodyObj = JSON.parse(body);
                        if (!bodyObj.hasOwnProperty(fieldPair.key)) {
                            bodyObj[fieldPair.key] = fieldPair.value;
                            body = JSON.stringify(bodyObj);
                        }
                    } catch (e) {
                        // If body is not valid JSON, leave it unchanged
                    }
                }
            }
            return body;
        };

        /**
         * Check if URL should be skipped from interception
         * @param {string} url
         * @return {boolean}
         */
        const shouldSkipUrl = function(url) {
            if (!url || typeof url !== 'string') return false;

            // Whitelist of URLs we should NOT intercept
            const skipUrls = [
                'google.com/recaptcha',
                'gstatic.com/recaptcha',
                'recaptcha.google.com',
                'recaptcha.net',
                'www.google.com/recaptcha',
                'apis.google.com',
                'paypal.com',
                'api.paypal.com',
                'www.paypal.com',
                'js.stripe.com',
                'api.stripe.com',
                'checkout.stripe.com',
                'api.doboard.com',
            ];

            return skipUrls.some((skipUrl) => url.includes(skipUrl));
        };

        // Logic for iframes that use common general window fetch

        /**
         * Run the matching external form handler(s), if any, and return
         * whether the original fetch request should be prevented.
         * @param {string} url
         * @param {Array} args Original fetch() arguments.
         * @return {Promise<boolean>}
         */
        const processIframeCommonFetch = async function(url, args) {
            if (!+ctPublic.settings__forms__check_external) {
                return false;
            }

            for (const handler of iframeCommonFetchHandlers) {
                if (handler.matches(url, args)) {
                    const form = handler.getForm();
                    const blocked = await runIframeCommonFetchCheck(form);
                    if (blocked) {
                        return true;
                    }
                }
            }

            return false;
        };

        /**
         * Config-driven list of external form providers.
         * Adding a new provider only requires a new entry here — no need
         * to duplicate the Promise/AJAX/blocked-check boilerplate above.
         */
        const iframeCommonFetchHandlers = [
            {
                name: 'bitrix24',
                matches: (url, args) =>
                    document.querySelector('.b24-form') &&
                    url.includes('bitrix/services/main/ajax.php?action=crm.site.form.fill') &&
                    args[1].body instanceof FormData,
                getForm: () => document.querySelector('.b24-form form'),
            },
            {
                name: 'sender',
                matches: (url, args) =>
                    url.includes('stats.sender.net/forms') &&
                    typeof args[1].body === 'string',
                getForm: () => {
                    const iframes = document.querySelectorAll('iframe');
                    for (let i = 0; i < iframes.length; i++) {
                        try {
                            // contentDocument access can throw on cross-origin iframes
                            const doc = iframes[i].contentDocument;
                            if (doc && doc.querySelectorAll('#sender-form-content').length > 0) {
                                return doc.querySelector('#sender-form-content');
                            }
                        } catch (e) {
                            // Ignore inaccessible (cross-origin) iframes
                        }
                    }
                    return null;
                },
            },
        ];

        /**
         * Run the CleanTalk ajax check for a given external form and decide
         * whether the original fetch request should be blocked.
         * Centralizes the isInternalCall flag handling, the sendAJAX call,
         * and the "blocked" detection so providers don't duplicate this logic.
         * @param {HTMLFormElement|null} form
         * @return {Promise<boolean>} True if the request should be blocked.
         */
        const runIframeCommonFetchCheck = async function(form) {
            if (!form) {
                return false;
            }

            const data = collectIframeFormFields(form);

            // Set internal call flag before making our own AJAX request
            isInternalCall = true;
            try {
                // Check form request - wrap in Promise to wait for completion
                const result = await new Promise((resolve, reject) => {
                    apbct_public_sendAJAX(
                        data,
                        {
                            async: true,
                            callback: resolve,
                            onErrorCallback: reject,
                        },
                    );
                });

                // blocked
                const isBlocked =
                    (result.apbct !== undefined && +result.apbct.blocked) ||
                    (result.data !== undefined && result.data.message !== undefined);

                if (isBlocked) {
                    new ApbctShowForbidden().parseBlockMessage(result);
                }

                return isBlocked;
            } catch (e) {
                return false;
            } finally {
                isInternalCall = false;
            }
        };

        // === Shared logic for external form providers (Bitrix24, sender.com, ...) ===

        /**
         * Collect form field values into a payload for the ajax check request.
         * Shared by all external form providers so each handler only needs
         * to know how to locate its own form element.
         * @param {HTMLFormElement} form
         * @return {object}
         */
        const collectIframeFormFields = function(form) {
            const data = {
                action: 'cleantalk_force_ajax_check',
            };

            for (const field of form.elements) {
                if (field.name) {
                    data[field.name] = field.value;
                }
            }

            if (+ctPublic.bot_detector_enabled) {
                data['ct_bot_detector_event_token'] = apbctLocalStorage.get('bot_detector_event_token');
            } else {
                data['ct_no_cookie_hidden_field'] = getNoCookieData();
            }

            return data;
        };

        // MAIN FETCH INTERCEPT LOGIC - OVERRIDE WINDOW.FETCH

        window.fetch = async function(...args) {
            // Prevent recursion - if this is our internal call, pass through without processing
            if (isInternalCall) {
                return originalFetch.apply(this, args);
            }

            try {
                // Get URL from args
                const url = typeof args[0] === 'string' ? args[0] : (args[0]?.url || '');

                // Skip critical services (reCAPTCHA, PayPal, Stripe, etc.)
                if (shouldSkipUrl(url)) {
                    return originalFetch.apply(this, args);
                }

                // Reset flag for each new request
                preventOriginalFetch = false;

                // If no data to process, exit early
                if (!args || !args[0] || !args[1] || !args[1].body) {
                    return originalFetch.apply(this, args);
                }

                // === Apbct FetchProxy forms ===
                const fetchProxyResult = await fetchProxyProtection.processFetch(args);
                if (fetchProxyResult === true) {
                    // Reject so form's error handler runs and stops the loading spinner
                    return Promise.reject(new Error('Forbidden'));
                }

                // === Metform ===
                if (
                    document.querySelectorAll('form.metform-form-content').length > 0 &&
                    typeof args[0].includes === 'function' &&
                    (args[0].includes('/wp-json/metform/') ||
                        (ctPublicFunctions._rest_url && (() => {
                            try {
                                return args[0].includes(new URL(ctPublicFunctions._rest_url).pathname + 'metform/');
                            } catch (e) {
                                return false;
                            }
                        })())
                    )
                ) {
                    try {
                        args[1].body = attachFieldsToBody(
                            args[1].body,
                            selectFieldsData(+ctPublic.bot_detector_enabled),
                        );
                    } catch (e) {
                        // Continue even if error
                    }
                }

                // === Elementor Pro Atomic Forms (Elementor v4 e-form widget) ===
                if (
                    args[1].body instanceof FormData &&
                    args[1].body.get('action') === 'elementor_pro_atomic_forms_send_form'
                ) {
                    try {
                        const atomicFormBody = args[1].body;
                        const fieldPairs = [
                            selectFieldsData(false),
                            apbctGetBrowserStatePair(),
                        ];
                        if (+ctPublic.bot_detector_enabled) {
                            fieldPairs.push(selectFieldsData(true));
                        }
                        for (const pair of fieldPairs) {
                            if (pair && !atomicFormBody.has(pair.key)) {
                                atomicFormBody.append(pair.key, pair.value);
                            }
                        }
                        handler.attachElementorAtomicVisibleFields(atomicFormBody);
                    } catch (e) {
                        // Continue even if error
                    }
                }

                // === WP Recipe Maker ===
                if (
                    document.querySelectorAll('form.wprm-user-ratings-modal-stars-container').length > 0 &&
                    typeof args[0].includes === 'function' &&
                    args[0].includes('/wp-json/wp-recipe-maker/')
                ) {
                    try {
                        args[1].body = attachFieldsToBody(
                            args[1].body,
                            selectFieldsData(+ctPublic.bot_detector_enabled),
                        );
                    } catch (e) {
                        // Continue even if error
                    }
                }

                // === BuddyNext register===
                if (
                    document.querySelectorAll('form.bn-auth-form').length > 0 &&
                    typeof args[0].includes === 'function' &&
                    args[0].includes('/wp-json/buddynext/v1/auth/register')
                ) {
                    try {
                        args[1].body = attachFieldsToBody(
                            args[1].body,
                            selectFieldsData(+ctPublic.bot_detector_enabled),
                        );
                    } catch (e) {
                        // Continue even if error
                    }
                }

                // === LeakyPaywall register===
                if (
                    (
                        document.querySelectorAll('form.lp-list-builder__form').length > 0 ||
                        document.querySelectorAll('form.lp-list-builder-auth__form').length > 0
                    ) &&
                    typeof args[0].includes === 'function' &&
                    args[0].includes('/wp-json/lp-list-builder/v1')
                ) {
                    try {
                        args[1].body = attachFieldsToBody(
                            args[1].body,
                            selectFieldsData(+ctPublic.bot_detector_enabled),
                        );
                    } catch (e) {
                        // Continue even if error
                    }
                }

                // === WooCommerce add to cart (direct add-item URL) ===
                if (
                    (
                        document.querySelectorAll(
                            'button.add_to_cart_button, button.ajax_add_to_cart, button.single_add_to_cart_button',
                        ).length > 0 ||
                        document.querySelectorAll('a.add_to_cart_button').length > 0
                    ) &&
                    args[0].includes('/wc/store/v1/cart/add-item')
                ) {
                    try {
                        if (+ctPublic.settings__forms__wc_add_to_cart) {
                            args[1].body = attachFieldsToBody(
                                args[1].body,
                                selectFieldsData(+ctPublic.bot_detector_enabled),
                            );
                        }
                    } catch (e) {
                        // Continue even if error
                    }
                }

                // === WooCommerce add to cart (batch API - /wc/store/v1/batch) ===
                if (
                    +ctPublic.settings__forms__wc_add_to_cart &&
                    (
                        document.querySelectorAll(
                            'button.add_to_cart_button, button.ajax_add_to_cart, button.single_add_to_cart_button',
                        ).length > 0 ||
                        document.querySelectorAll('a.add_to_cart_button').length > 0
                    ) &&
                    args[0].includes('/wc/store/v1/batch') &&
                    typeof args[1].body === 'string'
                ) {
                    try {
                        const batchPayload = JSON.parse(args[1].body);
                        if (batchPayload.requests && Array.isArray(batchPayload.requests)) {
                            const fieldPair = selectFieldsData(+ctPublic.bot_detector_enabled);
                            const browserState = apbctGetBrowserStatePair();
                            for (const req of batchPayload.requests) {
                                const isAddItem = req.path === '/wc/store/v1/cart/add-item';
                                if (isAddItem && req.body && fieldPair && fieldPair.key) {
                                    req.body[fieldPair.key] = fieldPair.value;
                                }
                                if (isAddItem && req.body && browserState) {
                                    req.body[browserState.key] = browserState.value;
                                }
                            }
                            args[1].body = JSON.stringify(batchPayload);
                        }
                    } catch (e) {
                        // Continue even if error
                    }
                }

                // === Bitrix24 / sender.com external forms (config-driven, see externalFormHandlers) ===
                preventOriginalFetch = await processIframeCommonFetch(url, args);

                // Return original fetch result if not prevented
                if (!preventOriginalFetch) {
                    return originalFetch.apply(this, args);
                }
            } catch (error) {
                // In case of any error in our interceptor, call original fetch
                return originalFetch.apply(this, args);
            }
        };
    }

    /**
     * Prepare jQuery.ajaxPrefilter to add CleanTalk data to jQuery ajax requests.
     * Notes:
     * - ajaxSetup.beforeSend is not used: a request can supply its own beforeSend and drop the default.
     * - ajaxPrefilter runs for every jQuery ajax call after options are merged, so injection is guaranteed.
     * - Form signs are checked on the request data/url at send time.
     * - Any sign of the form HTML of the caller is insignificant in this process.
     * - This is the only place where we can found hard dependency on jQuery, if the form use it - the script
     * will work independing if jQuery is loaded by CleanTalk or not
     * @return {void}
     */
    catchJqueryAjax() {
        if ( typeof jQuery !== 'undefined' && typeof jQuery.ajaxPrefilter === 'function' ) {
            jQuery.ajaxPrefilter(function(options, originalOptions, jqXHR) {
                const handler = new ApbctHandler();
                const sourceSign = handler.searchSignsForJQAjaxInjection(options, originalOptions);
                if (sourceSign.found !== false) {
                    options.data = handler.injectCleantalkDataToJQAjax(
                        sourceSign,
                        handler.getJQAjaxPayloadForInject(options, originalOptions),
                        options,
                    );
                }
            });
        }
    }

    /**
     * jQuery.param() on URLSearchParams/FormData can collapse options.data to "".
     * Sign search already falls back to originalOptions; inject must use that payload too.
     * @param {object} options
     * @param {object=} originalOptions
     * @return {*}
     */
    getJQAjaxPayloadForInject(options, originalOptions) {
        const current = options && options.data;
        const original = originalOptions && originalOptions.data;
        if ( this.jqAjaxPayloadWasCollapsed(current, original) ) {
            return original;
        }
        return current;
    }

    /**
     * @param {*} current
     * @param {*} original
     * @return {boolean}
     */
    jqAjaxPayloadWasCollapsed(current, original) {
        if ( original === null || typeof original === 'undefined' ) {
            return false;
        }
        if ( current === original ) {
            return false;
        }
        const currentEmpty = current === '' || current === null || typeof current === 'undefined';
        if ( !currentEmpty ) {
            return false;
        }
        if ( typeof original === 'string' ) {
            return original !== '';
        }
        return this.isJQAjaxFormData(original) ||
            this.isJQAjaxURLSearchParams(original) ||
            this.isJQAjaxPlainObjectOrArray(original);
    }

    /**
     * Normalize jQuery ajax data to a query string for sign search.
     * Objects and serializeArray are read structurally so search never calls jQuery.param.
     * Also reads known sign fields from the URL (IE11 FormData cannot be enumerated).
     * @param {object} ajaxObject Ajax options object.
     * @return {string}
     */
    getJQAjaxDataAsString(ajaxObject) {
        if ( !ajaxObject || typeof ajaxObject !== 'object' ) {
            return '';
        }
        let fromData = '';
        if ( typeof ajaxObject.data === 'string' ) {
            fromData = ajaxObject.data;
        } else if ( this.isJQAjaxPlainObjectOrArray(ajaxObject.data) ) {
            fromData = this.getStructuredJQAjaxSignString(ajaxObject.data);
        } else if ( this.isJQAjaxURLSearchParams(ajaxObject.data) ) {
            fromData = this.collectKnownSignStringFromKeyValueBag(ajaxObject.data);
        } else if ( this.isJQAjaxFormData(ajaxObject.data) ) {
            fromData = this.collectKnownSignStringFromKeyValueBag(ajaxObject.data);
        }
        // Native IE11 FormData is write-only (no get/forEach/entries). Signs then come from the URL.
        const fromUrl = this.collectKnownSignStringFromUrl(ajaxObject.url);
        if ( fromData && fromUrl ) {
            return fromData + '&' + fromUrl;
        }
        return fromData || fromUrl;
    }

    /**
     * Build a sign string from top-level fields without serializing the whole payload.
     * @param {object|Array} data
     * @return {string}
     */
    getStructuredJQAjaxSignString(data) {
        if ( Object.prototype.toString.call(data) === '[object Array]' ) {
            return this.getSerializeArraySignString(data);
        }
        const parts = [];
        const action = this.getPlainObjectSignField(data, 'action');
        if ( typeof action === 'string' && action !== '' ) {
            parts.push('action=' + action);
        }
        const nonce = this.getPlainObjectSignField(data, 'ur_frontend_form_nonce');
        if ( nonce !== null ) {
            parts.push('ur_frontend_form_nonce=' + nonce);
        }
        if ( this.plainObjectHasTwtCcSignup(data) ) {
            parts.push('twt_cc_signup=1');
        }
        return parts.join('&');
    }

    /**
     * Read action/nonce from top-level, data[key], or nested data.key.
     * @param {object} data
     * @param {string} key
     * @return {string|number|null}
     */
    getPlainObjectSignField(data, key) {
        if ( !data || typeof data !== 'object' ) {
            return null;
        }
        if ( this.isJQAjaxScalarSignValue(data[key]) ) {
            return data[key];
        }
        const bracketKey = 'data[' + key + ']';
        if ( this.isJQAjaxScalarSignValue(data[bracketKey]) ) {
            return data[bracketKey];
        }
        if (
            data.data &&
            typeof data.data === 'object' &&
            Object.prototype.toString.call(data.data) !== '[object Array]' &&
            this.isJQAjaxScalarSignValue(data.data[key])
        ) {
            return data.data[key];
        }
        return null;
    }

    /**
     * @param {*} value
     * @return {boolean}
     */
    isJQAjaxScalarSignValue(value) {
        return typeof value === 'string' || typeof value === 'number';
    }

    /**
     * @param {object} data
     * @param {number=} depth
     * @return {boolean}
     */
    plainObjectHasTwtCcSignup(data, depth) {
        if ( !data || typeof data !== 'object' ) {
            return false;
        }
        if ( typeof depth === 'undefined' ) {
            depth = 0;
        }
        if ( depth > 2 ) {
            return false;
        }
        for ( const key in data ) {
            if ( !Object.prototype.hasOwnProperty.call(data, key) ) {
                continue;
            }
            const normalizedKey = this.unwrapJQAjaxFormDataKey(key);
            if ( normalizedKey === 'twt_cc_signup' || key.indexOf('twt_cc_signup') !== -1 ) {
                return true;
            }
            const value = data[key];
            if ( typeof value === 'string' && value.indexOf('twt_cc_signup') !== -1 ) {
                return true;
            }
            if (
                value &&
                typeof value === 'object' &&
                Object.prototype.toString.call(value) !== '[object Array]'
            ) {
                if ( this.plainObjectHasTwtCcSignup(value, depth + 1) ) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * @param {Array} entries
     * @return {string}
     */
    getSerializeArraySignString(entries) {
        const parts = [];
        for ( let i = 0; i < entries.length; i++ ) {
            const entry = entries[i];
            if ( !entry || typeof entry !== 'object' || typeof entry.name !== 'string' ) {
                continue;
            }
            const value = entry.value;
            const normalizedKey = this.unwrapJQAjaxFormDataKey(entry.name);
            if ( this.isJQAjaxKnownSignField(normalizedKey, value) ) {
                parts.push(normalizedKey + '=' + value);
            }
        }
        return parts.join('&');
    }

    /**
     * True for serializeArray payloads, including an empty array.
     * @param {Array} data
     * @return {boolean}
     */
    isJQAjaxSerializeArray(data) {
        if ( Object.prototype.toString.call(data) !== '[object Array]' ) {
            return false;
        }
        for ( let i = 0; i < data.length; i++ ) {
            const entry = data[i];
            if ( !entry || typeof entry !== 'object' || typeof entry.name !== 'string' ) {
                return false;
            }
        }
        return true;
    }

    /**
     * Cross-realm URLSearchParams (instanceof fails across windows).
     * @param {*} data
     * @return {boolean}
     */
    isJQAjaxURLSearchParams(data) {
        if ( !data || typeof data !== 'object' || typeof data.append !== 'function' ) {
            return false;
        }
        if ( this.isJQAjaxPlainObjectOrArray(data) ) {
            return false;
        }
        const tag = Object.prototype.toString.call(data);
        if ( tag === '[object URLSearchParams]' ) {
            return true;
        }
        if ( tag === '[object FormData]' ) {
            return false;
        }
        return typeof data.sort === 'function' && typeof data.get === 'function';
    }

    /**
     * Cross-realm FormData, including common polyfills.
     * @param {*} data
     * @return {boolean}
     */
    isJQAjaxFormData(data) {
        if ( !data || typeof data !== 'object' || typeof data.append !== 'function' ) {
            return false;
        }
        if ( this.isJQAjaxPlainObjectOrArray(data) || this.isJQAjaxURLSearchParams(data) ) {
            return false;
        }
        const tag = Object.prototype.toString.call(data);
        if ( tag === '[object FormData]' ) {
            return true;
        }
        if ( tag === '[object Headers]' || typeof data.getSetCookie === 'function' ) {
            return false;
        }
        return typeof data.forEach === 'function' ||
            typeof data.get === 'function' ||
            typeof data.entries === 'function';
    }

    /**
     * Collect only known sign fields from FormData / URLSearchParams.
     * Unwrap data[action] so later action=... checks match.
     * @param {FormData|URLSearchParams} bag
     * @return {string}
     */
    collectKnownSignStringFromKeyValueBag(bag) {
        const knownKeys = this.getJQAjaxKnownSignKeys();
        const unwrapKey = this.unwrapJQAjaxFormDataKey;
        const parts = [];
        const collected = this.forEachJQAjaxKeyValueBag(bag, function(value, key) {
            if ( typeof value !== 'string' && typeof value !== 'number' ) {
                return;
            }
            const valueAsString = String(value);
            const normalizedKey = unwrapKey(key);
            if (
                knownKeys[normalizedKey] ||
                valueAsString.indexOf('twt_cc_signup') !== -1 ||
                normalizedKey.indexOf('twt_cc_signup') !== -1
            ) {
                parts.push(normalizedKey + '=' + valueAsString);
            }
        });
        if ( collected ) {
            return parts.join('&');
        }
        if ( typeof bag.get !== 'function' ) {
            return '';
        }
        const keysToProbe = [
            'action',
            'ur_frontend_form_nonce',
            'twt_cc_signup',
        ];
        const getParts = [];
        for ( let i = 0; i < keysToProbe.length; i++ ) {
            const key = keysToProbe[i];
            const value = this.getFormDataScalarValue(bag, [key, 'data[' + key + ']']);
            if ( value !== null ) {
                getParts.push(key + '=' + value);
            }
        }
        return getParts.join('&');
    }

    /**
     * Known sign fields from a request URL query. IE11-safe (no URLSearchParams).
     * @param {string} url
     * @return {string}
     */
    collectKnownSignStringFromUrl(url) {
        if ( typeof url !== 'string' || url === '' ) {
            return '';
        }
        const queryIndex = url.indexOf('?');
        if ( queryIndex === -1 || queryIndex === url.length - 1 ) {
            return '';
        }
        const hashIndex = url.indexOf('#', queryIndex);
        const query = hashIndex === -1 ?
            url.slice(queryIndex + 1) :
            url.slice(queryIndex + 1, hashIndex);
        const knownKeys = this.getJQAjaxKnownSignKeys();
        const unwrapKey = this.unwrapJQAjaxFormDataKey;
        const parts = [];
        const pairs = query.split('&');
        for ( let i = 0; i < pairs.length; i++ ) {
            const pair = pairs[i];
            if ( !pair ) {
                continue;
            }
            const eq = pair.indexOf('=');
            let rawKey = eq === -1 ? pair : pair.slice(0, eq);
            let rawValue = eq === -1 ? '' : pair.slice(eq + 1);
            try {
                rawKey = decodeURIComponent(rawKey.replace(/\+/g, ' '));
                rawValue = decodeURIComponent(rawValue.replace(/\+/g, ' '));
            } catch (e) {
                continue;
            }
            const normalizedKey = unwrapKey(rawKey);
            if (
                knownKeys[normalizedKey] ||
                rawValue.indexOf('twt_cc_signup') !== -1 ||
                normalizedKey.indexOf('twt_cc_signup') !== -1
            ) {
                parts.push(normalizedKey + '=' + rawValue);
            }
        }
        return parts.join('&');
    }

    /**
     * Walk FormData/URLSearchParams via forEach, then entries() for polyfills that only have an iterator.
     * @param {FormData|URLSearchParams} bag
     * @param {Function} callback
     * @return {boolean}
     */
    forEachJQAjaxKeyValueBag(bag, callback) {
        if ( typeof bag.forEach === 'function' ) {
            try {
                bag.forEach(callback);
                return true;
            } catch (e) {
                // Fall through to entries().
            }
        }
        if ( typeof bag.entries !== 'function' ) {
            return false;
        }
        try {
            const iterator = bag.entries();
            if ( !iterator || typeof iterator.next !== 'function' ) {
                return false;
            }
            let step = iterator.next();
            while ( !step.done ) {
                const pair = step.value;
                if ( pair ) {
                    callback(pair[1], pair[0]);
                }
                step = iterator.next();
            }
            return true;
        } catch (e) {
            return false;
        }
    }

    /**
     * @return {Object}
     */
    getJQAjaxKnownSignKeys() {
        const knownKeys = Object.create(null);
        knownKeys.action = true;
        knownKeys.ur_frontend_form_nonce = true;
        knownKeys.twt_cc_signup = true;
        return knownKeys;
    }

    /**
     * @param {string} normalizedKey
     * @param {*} value
     * @return {boolean}
     */
    isJQAjaxKnownSignField(normalizedKey, value) {
        if (
            normalizedKey === 'action' ||
            normalizedKey === 'ur_frontend_form_nonce' ||
            normalizedKey === 'twt_cc_signup' ||
            normalizedKey.indexOf('twt_cc_signup') !== -1
        ) {
            return true;
        }
        return typeof value === 'string' && value.indexOf('twt_cc_signup') !== -1;
    }

    /**
     * Treat data[action] as action for WP-style payloads.
     * @param {string} key
     * @return {string}
     */
    unwrapJQAjaxFormDataKey(key) {
        if ( typeof key !== 'string' ) {
            return '';
        }
        if ( key.length > 6 && key.indexOf('data[') === 0 && key.charAt(key.length - 1) === ']' ) {
            return key.slice(5, -1);
        }
        return key;
    }

    /**
     * @param {FormData} formData
     * @param {Array.<string>} keys
     * @return {string|number|null}
     */
    getFormDataScalarValue(formData, keys) {
        for ( let i = 0; i < keys.length; i++ ) {
            const value = formData.get(keys[i]);
            if ( value !== null && (typeof value === 'string' || typeof value === 'number') ) {
                return value;
            }
        }
        return null;
    }

    /**
     * True for arrays and plain objects that jQuery.param can serialize safely.
     * @param {*} data
     * @return {boolean}
     */
    isJQAjaxPlainObjectOrArray(data) {
        if ( data === null || typeof data !== 'object' ) {
            return false;
        }
        if ( Object.prototype.toString.call(data) === '[object Array]' ) {
            return true;
        }
        if ( typeof jQuery !== 'undefined' && typeof jQuery.isPlainObject === 'function' ) {
            return jQuery.isPlainObject(data);
        }
        const proto = Object.getPrototypeOf(data);
        return proto === Object.prototype || proto === null;
    }

    /**
     * Search for sign within AJAX data to do inject CleanTalk data.
     * @param {object} ajaxObject Ajax object.
     * @param {object=} originalOptions Original jQuery ajax options before merge.
     * @return {{found: boolean, keepUnwrapped: boolean, attachVisibleFieldsData: boolean}}
     */
    searchSignsForJQAjaxInjection(ajaxObject, originalOptions) {
        let sourceSign = {
            'found': false,
            'keepUnwrapped': false,
            'attachVisibleFieldsData': false,
        };
        let dataString = this.getJQAjaxDataAsString(ajaxObject);
        if ( !dataString && originalOptions && originalOptions !== ajaxObject ) {
            dataString = this.getJQAjaxDataAsString(originalOptions);
        }

        if ( dataString.indexOf('action=fl_builder_subscribe_form_submit') !== -1 ) {
            sourceSign.found = 'fl_builder_subscribe_form_submit';
        }
        if ( dataString.indexOf('twt_cc_signup') !== -1 ) {
            sourceSign.found = 'twt_cc_signup';
        }
        if ( dataString.indexOf('action=mailpoet') !== -1 ) {
            sourceSign.found = 'action=mailpoet';
            sourceSign.attachVisibleFieldsData = true;
        }
        if (
            dataString.indexOf('action=user_registration') !== -1 &&
            dataString.indexOf('ur_frontend_form_nonce') !== -1
        ) {
            sourceSign.found = 'action=user_registration';
        }
        if ( dataString.indexOf('action=happyforms_message') !== -1 ) {
            sourceSign.found = 'action=happyforms_message';
        }
        if ( dataString.indexOf('action=new_activity_comment') !== -1 ) {
            sourceSign.found = 'action=new_activity_comment';
        }
        if ( dataString.indexOf('action=wwlc_create_user') !== -1 ) {
            sourceSign.found = 'action=wwlc_create_user';
        }
        if ( dataString.indexOf('action=WPBC_AJX_BOOKING__CREATE') !== -1 ) {
            sourceSign.found = 'action=WPBC_AJX_BOOKING__CREATE';
            sourceSign.keepUnwrapped = true;
            sourceSign.attachVisibleFieldsData = true;
        }
        if ( dataString.indexOf('action=drplus_signup') !== -1 ) {
            sourceSign.found = 'action=drplus_signup';
            sourceSign.keepUnwrapped = true;
        }
        if ( dataString.indexOf('action=bt_cc') !== -1 ) {
            sourceSign.found = 'action=bt_cc';
            sourceSign.keepUnwrapped = true;
        }
        if ( dataString.indexOf('action=wpr_form_builder_email') !== -1 ) {
            sourceSign.found = 'action=wpr_form_builder_email';
            sourceSign.keepUnwrapped = true;
        }
        if ( dataString.indexOf('action=nf_ajax_submit') !== -1 ) {
            sourceSign.found = 'action=nf_ajax_submit';
            sourceSign.keepUnwrapped = true;
            sourceSign.attachVisibleFieldsData = true;
        }
        if (
            dataString.indexOf('action=uael_register_user') !== -1 &&
            ctPublic.data__cookies_type === 'none'
        ) {
            sourceSign.found = 'action=uael_register_user';
            sourceSign.keepUnwrapped = true;
        }
        if ( dataString.indexOf('action=SQBSubmitQuizAjax') !== -1 ) {
            sourceSign.found = 'action=SQBSubmitQuizAjax';
            sourceSign.keepUnwrapped = true;
        }
        if ( dataString.indexOf('action=user_registration_user_form_submit') !== -1 ) {
            sourceSign.found = 'action=user_registration_user_form_submit';
            sourceSign.keepUnwrapped = true;
            sourceSign.attachVisibleFieldsData = true;
        }
        if ( dataString.indexOf('action=bloom_subscribe') !== -1 ) {
            sourceSign.found = 'action=bloom_subscribe';
            sourceSign.keepUnwrapped = true;
        }
        if (
            this.isJQAjaxFormData(ajaxObject.data) &&
            typeof ajaxObject.data.get === 'function' &&
            ajaxObject.data.get('action') === 'pafe_ajax_form_builder'
        ) {
            sourceSign.found = 'action=pafe_ajax_form_builder';
            sourceSign.keepUnwrapped = true;
        } else if ( dataString.indexOf('action=pafe_ajax_form_builder') !== -1 ) {
            sourceSign.found = 'action=pafe_ajax_form_builder';
            sourceSign.keepUnwrapped = true;
        }

        // WooCommerce Stripe UPE confirms the card on Add payment method before the form is posted.
        // Keep the token unwrapped: PHP reads the top-level POST field.
        if ( dataString.indexOf('action=wc_stripe_create_and_confirm_setup_intent') !== -1 ) {
            sourceSign.found = 'action=wc_stripe_create_and_confirm_setup_intent';
            sourceSign.keepUnwrapped = true;
        }

        // woocommerce add to cart is based on URL
        if ( typeof ajaxObject.url === 'string' && ajaxObject.url.indexOf('wc-ajax=add_to_cart') !== -1 ) {
            sourceSign.found = 'wc-ajax=add_to_cart';
            // GET/HEAD: PHP reads Get::get('ct_bot_detector_event_token'), not data[...].
            if ( this.isJQAjaxNoContentMethod(ajaxObject) ) {
                sourceSign.keepUnwrapped = true;
            }
        }

        return sourceSign;
    }

    /**
     * Inject CleanTalk data into jQuery ajax payload of any supported type.
     * @param {object} sourceSign
     * @param {*} ajaxData
     * @param {object=} ajaxOptions jQuery ajax options (traditional, processData, contentType).
     * Keep URLSearchParams/objects when processData or contentType is false.
     * URLSearchParams must also disable processData, or jQuery.param() later yields "".
     * GET/HEAD never keep the original type: jQuery only puts string data on the URL.
     * @return {*}
     */
    injectCleantalkDataToJQAjax(sourceSign, ajaxData, ajaxOptions) {
        const traditional = ajaxOptions && ajaxOptions.traditional;
        const keepOriginalType = !this.isJQAjaxNoContentMethod(ajaxOptions) && !!(ajaxOptions && (
            ajaxOptions.processData === false ||
            ajaxOptions.contentType === false
        ));

        if ( ajaxData === null || typeof ajaxData === 'undefined' ) {
            return this.injectCleantalkDataToJQAjaxString(sourceSign, '');
        }
        if ( typeof ajaxData === 'string' ) {
            return this.injectCleantalkDataToJQAjaxString(sourceSign, ajaxData);
        }
        if ( this.isJQAjaxPlainObjectOrArray(ajaxData) ) {
            if ( keepOriginalType ) {
                if ( Object.prototype.toString.call(ajaxData) === '[object Array]' ) {
                    if ( this.isJQAjaxSerializeArray(ajaxData) ) {
                        return this.injectCleantalkDataToJQAjaxSerializeArray(sourceSign, ajaxData);
                    }
                    return ajaxData;
                }
                return this.injectCleantalkDataToJQAjaxPlainObject(sourceSign, ajaxData);
            }
            try {
                if ( typeof jQuery !== 'undefined' && typeof jQuery.param === 'function' ) {
                    return this.injectCleantalkDataToJQAjaxString(
                        sourceSign,
                        jQuery.param(ajaxData, traditional),
                    );
                }
            } catch (e) {
                return ajaxData;
            }
            return ajaxData;
        }
        if ( this.isJQAjaxURLSearchParams(ajaxData) ) {
            if ( keepOriginalType ) {
                this.preserveJQAjaxURLSearchParamsOptions(ajaxOptions);
                return this.injectCleantalkDataToJQAjaxKeyValue(
                    sourceSign,
                    this.cloneURLSearchParams(ajaxData),
                );
            }
            return this.injectCleantalkDataToJQAjaxString(sourceSign, ajaxData.toString());
        }
        if ( this.isJQAjaxFormData(ajaxData) ) {
            if ( this.isJQAjaxNoContentMethod(ajaxOptions) ) {
                return this.injectCleantalkDataToJQAjaxString(
                    sourceSign,
                    this.serializeJQAjaxKeyValueBag(ajaxData),
                );
            }
            this.preserveJQAjaxFormDataOptions(ajaxOptions);
            return this.injectCleantalkDataToJQAjaxFormData(
                sourceSign,
                this.cloneFormData(ajaxData),
            );
        }
        return ajaxData;
    }

    /**
     * GET/HEAD have no body. Missing type is GET (jQuery default).
     * @param {object=} ajaxOptions
     * @return {boolean}
     */
    isJQAjaxNoContentMethod(ajaxOptions) {
        if ( !ajaxOptions || typeof ajaxOptions !== 'object' ) {
            return false;
        }
        const type = ajaxOptions.type || ajaxOptions.method;
        if ( typeof type !== 'string' || type === '' ) {
            return true;
        }
        const method = type.toUpperCase();
        return method === 'GET' || method === 'HEAD';
    }

    /**
     * Collect CleanTalk fields to append to a key/value payload.
     * @param {object} sourceSign
     * @return {Array.<Array.<string>>}
     */
    getCleantalkJQAjaxFieldPairs(sourceSign) {
        const pairs = [];
        const wrapKey = function(key) {
            return sourceSign.keepUnwrapped ? key : 'data[' + key + ']';
        };

        if (
            +ctPublic.bot_detector_enabled &&
            apbctLocalStorage.get('bot_detector_event_token')
        ) {
            const token = this.toolGetEventToken();
            if ( token ) {
                pairs.push([wrapKey('ct_bot_detector_event_token'), token]);
            }
        } else {
            const noCookieData = getNoCookieData();
            if ( noCookieData ) {
                pairs.push([wrapKey('ct_no_cookie_hidden_field'), noCookieData]);
            }
        }

        const browserState = apbctGetBrowserStatePair();
        if ( browserState ) {
            const browserStateKey = sourceSign.keepUnwrapped ?
                browserState.key :
                'data[' + browserState.key + ']';
            pairs.push([browserStateKey, browserState.value]);
        }

        return pairs;
    }

    /**
     * jQuery.param(FormData) after the prefilter yields "". Keep the body as FormData.
     * @param {object=} ajaxOptions
     * @return {void}
     */
    preserveJQAjaxFormDataOptions(ajaxOptions) {
        if ( !ajaxOptions || typeof ajaxOptions !== 'object' ) {
            return;
        }
        ajaxOptions.processData = false;
        ajaxOptions.contentType = false;
    }

    /**
     * jQuery.param(URLSearchParams) after the prefilter yields "". Keep the body as URLSearchParams.
     * @param {object=} ajaxOptions
     * @return {void}
     */
    preserveJQAjaxURLSearchParamsOptions(ajaxOptions) {
        if ( !ajaxOptions || typeof ajaxOptions !== 'object' ) {
            return;
        }
        ajaxOptions.processData = false;
    }

    /**
     * Read a FormData field via get(), forEach(), or entries().
     * Native IE11 FormData is write-only and cannot be read.
     * @param {FormData} formData
     * @param {Array.<string>} keys
     * @return {*}
     */
    getFormDataField(formData, keys) {
        if ( typeof formData.get === 'function' ) {
            for ( let i = 0; i < keys.length; i++ ) {
                const value = formData.get(keys[i]);
                if ( value !== null && typeof value !== 'undefined' ) {
                    return value;
                }
            }
        }
        if ( typeof formData.forEach === 'function' ) {
            let found = null;
            formData.forEach(function(value, key) {
                if ( found !== null ) {
                    return;
                }
                for ( let i = 0; i < keys.length; i++ ) {
                    if ( key === keys[i] ) {
                        found = value;
                        return;
                    }
                }
            });
            if ( found !== null ) {
                return found;
            }
        }
        if ( typeof formData.entries === 'function' ) {
            try {
                const iterator = formData.entries();
                if ( iterator && typeof iterator.next === 'function' ) {
                    let step = iterator.next();
                    while ( !step.done ) {
                        const pair = step.value;
                        if ( pair ) {
                            for ( let i = 0; i < keys.length; i++ ) {
                                if ( pair[0] === keys[i] ) {
                                    return pair[1];
                                }
                            }
                        }
                        step = iterator.next();
                    }
                }
            } catch (e) {
                return null;
            }
        }
        return null;
    }

    /**
     * Clone URLSearchParams so the caller's instance is not mutated.
     * @param {URLSearchParams} params
     * @return {URLSearchParams}
     */
    cloneURLSearchParams(params) {
        const serialized = typeof params.toString === 'function' ? params.toString() : '';
        if ( typeof params.constructor === 'function' && params.constructor !== Object ) {
            try {
                return new params.constructor(serialized);
            } catch (e) {
                // Fall through to the current-window constructor.
            }
        }
        if ( typeof URLSearchParams === 'function' ) {
            try {
                return new URLSearchParams(serialized);
            } catch (e) {
                return params;
            }
        }
        return params;
    }

    /**
     * Clone FormData when it can be enumerated (forEach or entries); otherwise reuse.
     * @param {FormData} formData
     * @return {FormData}
     */
    cloneFormData(formData) {
        try {
            const clone = new FormData();
            const copied = this.forEachJQAjaxKeyValueBag(formData, function(value, key) {
                clone.append(key, value);
            });
            if ( copied ) {
                return clone;
            }
        } catch (e) {
            return formData;
        }
        return formData;
    }

    /**
     * Form-urlencoded string from FormData/URLSearchParams. Skip File/Blob values.
     * @param {FormData|URLSearchParams} bag
     * @return {string}
     */
    serializeJQAjaxKeyValueBag(bag) {
        const parts = [];
        const collected = this.forEachJQAjaxKeyValueBag(bag, function(value, key) {
            if ( typeof value !== 'string' && typeof value !== 'number' && typeof value !== 'boolean' ) {
                return;
            }
            parts.push(encodeURIComponent(String(key)) + '=' + encodeURIComponent(String(value)));
        });
        if ( collected ) {
            return parts.join('&');
        }
        return '';
    }

    /**
     * Inject CleanTalk fields into URLSearchParams without changing the payload type.
     * @param {object} sourceSign
     * @param {URLSearchParams} params
     * @return {URLSearchParams}
     */
    injectCleantalkDataToJQAjaxKeyValue(sourceSign, params) {
        const pairs = this.getCleantalkJQAjaxFieldPairs(sourceSign);
        for ( let i = 0; i < pairs.length; i++ ) {
            params.append(pairs[i][0], pairs[i][1]);
        }
        if ( sourceSign.attachVisibleFieldsData ) {
            const extractor = ApbctVisibleFieldsExtractor.createExtractor(sourceSign.found);
            if ( extractor ) {
                const extracted = extractor.extract(params.toString());
                if ( typeof extracted === 'string' ) {
                    params.append('apbct_visible_fields', extracted);
                }
            }
        }
        return params;
    }

    /**
     * Inject CleanTalk fields into a jQuery serializeArray payload.
     * @param {object} sourceSign
     * @param {Array} ajaxData
     * @return {Array}
     */
    injectCleantalkDataToJQAjaxSerializeArray(sourceSign, ajaxData) {
        const result = ajaxData.slice();
        const pairs = this.getCleantalkJQAjaxFieldPairs(sourceSign);
        for ( let i = 0; i < pairs.length; i++ ) {
            result.push({
                name: pairs[i][0],
                value: pairs[i][1],
            });
        }
        if ( sourceSign.attachVisibleFieldsData ) {
            const extractor = ApbctVisibleFieldsExtractor.createExtractor(sourceSign.found);
            if (
                extractor &&
                typeof jQuery !== 'undefined' &&
                typeof jQuery.param === 'function'
            ) {
                const extracted = extractor.extract(jQuery.param(ajaxData));
                if ( typeof extracted === 'string' ) {
                    result.push({
                        name: 'apbct_visible_fields',
                        value: extracted,
                    });
                }
            }
        }
        return result;
    }

    /**
     * Inject CleanTalk fields into a plain object without changing the payload type.
     * @param {object} sourceSign
     * @param {object} ajaxData
     * @return {object}
     */
    injectCleantalkDataToJQAjaxPlainObject(sourceSign, ajaxData) {
        const result = typeof jQuery !== 'undefined' && typeof jQuery.extend === 'function' ?
            jQuery.extend({}, ajaxData) :
            this.clonePlainObject(ajaxData);
        const pairs = this.getCleantalkJQAjaxFieldPairs(sourceSign);
        for ( let i = 0; i < pairs.length; i++ ) {
            result[pairs[i][0]] = pairs[i][1];
        }
        if ( sourceSign.attachVisibleFieldsData ) {
            const extractor = ApbctVisibleFieldsExtractor.createExtractor(sourceSign.found);
            if (
                extractor &&
                typeof jQuery !== 'undefined' &&
                typeof jQuery.param === 'function'
            ) {
                const extracted = extractor.extract(jQuery.param(ajaxData));
                if ( typeof extracted === 'string' ) {
                    result.apbct_visible_fields = extracted;
                }
            }
        }
        return result;
    }

    /**
     * IE11-safe shallow copy of a plain object.
     * @param {object} ajaxData
     * @return {object}
     */
    clonePlainObject(ajaxData) {
        const result = {};
        for ( const key in ajaxData ) {
            if ( Object.prototype.hasOwnProperty.call(ajaxData, key) ) {
                result[key] = ajaxData[key];
            }
        }
        return result;
    }

    /**
     * Injecting CleanTalk data to ajax data FormData object.
     * @param {object} sourceSign
     * @param {object} ajaxDataFormData
     * @return {object}
     */
    injectCleantalkDataToJQAjaxFormData(sourceSign, ajaxDataFormData) {
        if (
            typeof sourceSign !== 'object' ||
            !this.isJQAjaxFormData(ajaxDataFormData)
        ) {
            return ajaxDataFormData;
        }

        try {
            // Event token
            if (
                +ctPublic.bot_detector_enabled &&
                apbctLocalStorage.get('bot_detector_event_token')
            ) {
                const token = this.toolGetEventToken();
                if (token) {
                    if (sourceSign.keepUnwrapped) {
                        ajaxDataFormData.append('ct_bot_detector_event_token', token);
                    } else {
                        ajaxDataFormData.append('data[ct_bot_detector_event_token]', token);
                    }
                }
            } else {
                // No cookie data
                let noCookieData = getNoCookieData();
                if (noCookieData) {
                    if (sourceSign.keepUnwrapped) {
                        ajaxDataFormData.append('ct_no_cookie_hidden_field', noCookieData);
                    } else {
                        ajaxDataFormData.append('data[ct_no_cookie_hidden_field]', noCookieData);
                    }
                }
            }

            // Bot detector browser state
            const browserState = apbctGetBrowserStatePair();
            if (browserState) {
                if (sourceSign.keepUnwrapped) {
                    ajaxDataFormData.append(browserState.key, browserState.value);
                } else {
                    ajaxDataFormData.append('data[' + browserState.key + ']', browserState.value);
                }
            }

            // Visible fields
            if (sourceSign.attachVisibleFieldsData) {
                let visibleFieldsSearchResult = false;
                const extractor = ApbctVisibleFieldsExtractor.createExtractor(sourceSign.found);
                if (extractor) {
                    // Try to find form_id in FormData to find form container and
                    // collect visible fields only inside it
                    const formId = this.getFormDataField(
                        ajaxDataFormData,
                        ['form_id', 'data[form_id]'],
                    );
                    let container = null;
                    if (formId && typeof formId === 'string') {
                        // Sanitize formId to prevent selector injection
                        const sanitizedFormId = formId.replace(/["\\]/g, '');
                        // First, try to find by id
                        container = document.getElementById(sanitizedFormId);
                        // If not found, try to find by data-id
                        if (!container) {
                            container = document.querySelector('[data-id="' + sanitizedFormId + '"]');
                        }
                    }
                    if (container) {
                        // Collect all input, select, textarea inside the container
                        const fields = container.querySelectorAll('input, select, textarea');
                        // Use collectVisibleFields, passing an object with elements
                        const visibleFieldsObj = new ApbctAttachData().collectVisibleFields({elements: fields});
                        visibleFieldsSearchResult = JSON.stringify(visibleFieldsObj);
                    }
                }
                if (typeof visibleFieldsSearchResult === 'string' && visibleFieldsSearchResult.length > 0) {
                    ajaxDataFormData.append('apbct_visible_fields', visibleFieldsSearchResult);
                }
            }
        } catch (e) {
            // Silently fail to not break the original request
        }

        return ajaxDataFormData;
    }

    /**
     * Injecting CleanTalk data to ajax data string.
     * @param {object} sourceSign Object of found sign to intercept.
     * @param {string} ajaxDataString Original data string from ajax object.
     * @return {string}
     */
    injectCleantalkDataToJQAjaxString(sourceSign, ajaxDataString) {
        // something wrong with incoming data
        if (typeof sourceSign !== 'object' || typeof ajaxDataString !== 'string') {
            return ajaxDataString;
        }
        let eventToken = '';
        let noCookieData = '';
        let visibleFieldsString = '';
        let browserStateString = '';

        const browserState = apbctGetBrowserStatePair();
        if (browserState) {
            const browserStateKey = sourceSign.keepUnwrapped ?
                'apbct_browser_state' :
                'data%5Bapbct_browser_state%5D';
            browserStateString = browserStateKey + '=' + encodeURIComponent(browserState.value) + '&';
        }

        if (
            +ctPublic.bot_detector_enabled &&
            apbctLocalStorage.get('bot_detector_event_token')
        ) {
            const token = new ApbctHandler().toolGetEventToken();
            if (token) {
                if (sourceSign.keepUnwrapped) {
                    eventToken = 'ct_bot_detector_event_token=' + token + '&';
                } else {
                    eventToken = 'data%5Bct_bot_detector_event_token%5D=' + token + '&';
                }
            }
        } else {
            noCookieData = getNoCookieData();
            if (sourceSign.keepUnwrapped) {
                noCookieData = 'ct_no_cookie_hidden_field=' + encodeURIComponent(noCookieData) + '&';
            } else {
                noCookieData = 'data%5Bct_no_cookie_hidden_field%5D=' + encodeURIComponent(noCookieData) + '&';
            }
        }

        if (sourceSign.attachVisibleFieldsData) {
            let visibleFieldsSearchResult = false;

            const extractor = ApbctVisibleFieldsExtractor.createExtractor(sourceSign.found);
            if (extractor) { // Check if extractor was created
                visibleFieldsSearchResult = extractor.extract(ajaxDataString);
            }

            if (typeof visibleFieldsSearchResult === 'string') {
                let encoded = null;
                try {
                    encoded = encodeURIComponent(visibleFieldsSearchResult);
                    visibleFieldsString = 'apbct_visible_fields=' + encoded + '&';
                } catch (e) {
                    // do nothing
                }
            }
        }

        return noCookieData + eventToken + browserStateString + visibleFieldsString + ajaxDataString;
    }

    /**
     * Insert no_cookies_data to rest request
     * @return {void}
     */
    catchWCRestRequestAsMiddleware() {
        const ctPinDataToRequest = (options, next) => {
            if (
                typeof options !== 'object' ||
                options === null ||
                !options.hasOwnProperty('data') ||
                typeof options.data === 'undefined' ||
                !options.hasOwnProperty('path') ||
                typeof options.path === 'undefined'
            ) {
                return next(options);
            }

            // add to cart (batch uses body not data for request payload)
            if (options.data.hasOwnProperty('requests') &&
                options.data.requests.length > 0 &&
                options.data.requests[0].hasOwnProperty('path') &&
                options.data.requests[0].path === '/wc/store/v1/cart/add-item'
            ) {
                const reqBody = options.data.requests[0].body || (options.data.requests[0].body = {});
                if (
                    +ctPublic.bot_detector_enabled &&
                    apbctLocalStorage.get('bot_detector_event_token')
                ) {
                    reqBody.ct_bot_detector_event_token = localStorage.getItem('bot_detector_event_token');
                } else {
                    if (ctPublic.data__cookies_type === 'none') {
                        reqBody.ct_no_cookie_hidden_field = getNoCookieData();
                    }
                }
            }

            // checkout
            if (options.path.includes('/wc/store/v1/checkout')) {
                if (
                    +ctPublic.bot_detector_enabled &&
                    apbctLocalStorage.get('bot_detector_event_token')
                ) {
                    options.data.ct_bot_detector_event_token = localStorage.getItem('bot_detector_event_token');
                } else {
                    if (ctPublic.data__cookies_type === 'none') {
                        options.data.ct_no_cookie_hidden_field = getNoCookieData();
                    }
                }
            }

            return next(options);
        };

        if (window.hasOwnProperty('wp') &&
            window.wp.hasOwnProperty('apiFetch') &&
            typeof window.wp.apiFetch.use === 'function'
        ) {
            window.wp.apiFetch.use(ctPinDataToRequest);
        }
    }

    /**
     * Handle search forms middleware
     * @return {void}
     */
    searchFormMiddleware() {
        for (const _form of document.forms) {
            if (
                typeof ctPublic !== 'undefined' &&
                + ctPublic.settings__forms__search_test === 1 &&
                _form.getAttribute('apbct-form-sign') !== null &&
                _form.getAttribute('apbct-form-sign') === 'native_search'
            ) {
                // this handles search forms onsubmit process
                _form.apbctSearchPrevOnsubmit = _form.onsubmit;
                _form.onsubmit = (e) => this.searchFormHandler(e, _form);
            }
        }
    }

    /**
     * Handle search forms
     * @param {SubmitEvent} e
     * @param {object} targetForm
     * @return {void}
     */
    searchFormHandler(e, targetForm) {
        try {
            // get honeypot field and it's value
            const honeyPotField = targetForm.querySelector('[name*="apbct__email_id__"]');
            let hpValue = null;
            if (
                honeyPotField !== null &&
                honeyPotField.value !== null
            ) {
                hpValue = honeyPotField.value;
            }

            // get cookie data from storages
            let cleantalkStorageDataArray = getCleanTalkStorageDataArray();

            // get event token from storage
            let eventTokenLocalStorage = apbctLocalStorage.get('bot_detector_event_token');

            // if noCookie data or honeypot data is set, proceed handling
            if ( cleantalkStorageDataArray !== null || honeyPotField !== null || eventTokenLocalStorage !== null ) {
                e.preventDefault();
                const callBack = () => {
                    if (honeyPotField !== null) {
                        honeyPotField.parentNode.removeChild(honeyPotField);
                    }
                    if (typeof targetForm.apbctSearchPrevOnsubmit === 'function') {
                        targetForm.apbctSearchPrevOnsubmit();
                    } else {
                        HTMLFormElement.prototype.submit.call(targetForm);
                    }
                };

                let cookiesArray = cleantalkStorageDataArray;

                // if honeypot data provided add the fields to the parsed data
                if ( hpValue !== null ) {
                    cookiesArray.apbct_search_form__honeypot_value = hpValue;
                }

                // set event token
                cookiesArray.ct_bot_detector_event_token = eventTokenLocalStorage;

                // if the pixel needs to be decoded
                if (
                    typeof cookiesArray.apbct_pixel_url === 'string' &&
                    cookiesArray.apbct_pixel_url.indexOf('%3A') !== -1
                ) {
                    cookiesArray.apbct_pixel_url = decodeURIComponent(cookiesArray.apbct_pixel_url);
                }

                // data to JSON
                const parsedCookies = JSON.stringify(cookiesArray);

                // if any data provided, proceed data to xhr
                if ( typeof parsedCookies !== 'undefined' && parsedCookies.length !== 0 ) {
                    ctSetAlternativeCookie(
                        parsedCookies,
                        {callback: callBack, onErrorCallback: callBack, forceAltCookies: true},
                    );
                } else {
                    callBack();
                }
            }
        } catch (error) {
            console.warn('APBCT search form onsubmit handler error. ' + error);
        }
    }

    /**
     * Checking that the bot detector has loaded and received the event token for Anti-Crawler
     * @return {void}
     */
    toolForAntiCrawlerCheckDuringBotDetector() {
        const botDetectorIntervalSearch = setInterval(() => {
            if (localStorage.bot_detector_event_token) {
                ctSetCookie('apbct_bot_detector_exist', '1', '3600');
                clearInterval(botDetectorIntervalSearch);
            }
        }, 500);
    }

    /**
     * Get event token
     * @return {string|boolean}
     */
    toolGetEventToken() {
        let eventToken = localStorage.getItem('bot_detector_event_token');

        try {
            eventToken = JSON.parse(eventToken);
        } catch {
            eventToken = false;
        }

        if (eventToken !== null && eventToken !== false &&
            eventToken.hasOwnProperty('value') && eventToken.value !== ''
        ) {
            return eventToken.value;
        }

        return false;
    }
}

/**
 * Class for showing forbidden
 */
class ApbctShowForbidden {
    /**
     * Prepare block to intercept AJAX response
     * @return {void}
     */
    prepareBlockForAjaxForms() {
        /**
         * Prepare block message
         * @param {object} xhr
         * @return {void}
         */
        const prepareBlockMessage = function(xhr) {
            if (xhr.responseText &&
                xhr.responseText.indexOf('"apbct') !== -1 &&
                xhr.responseText.indexOf('DOCTYPE') === -1
            ) {
                try {
                    this.parseBlockMessage(JSON.parse(xhr.responseText));
                } catch (e) {
                    console.log(e.toString());
                }
            }
        }.bind(this);

        if (typeof jQuery !== 'undefined') {
            // Capturing responses and output block message for unknown AJAX forms
            if (typeof jQuery(document).ajaxComplete() !== 'function') {
                jQuery(document).on('ajaxComplete', function(event, xhr, settings) {
                    prepareBlockMessage(xhr);
                });
            } else {
                jQuery(document).ajaxComplete( function(event, xhr, settings) {
                    prepareBlockMessage(xhr);
                });
            }
        } else {
            // if Jquery is not avaliable try to use xhr
            if (typeof XMLHttpRequest !== 'undefined') {
                // Capturing responses and output block message for unknown AJAX forms
                document.addEventListener('readystatechange', function(event) {
                    if (event.target.readyState === 4) {
                        prepareBlockMessage(event.target);
                    }
                });
            }
        }
    }

    /**
     * Parse block message
     * @param {object} response
     * @return {void}
     */
    parseBlockMessage(response) {
        let msg = '';
        if (typeof response.apbct !== 'undefined') {
            response = response.apbct;
            if (response.blocked) {
                msg = response.comment;
            }
        }
        if (typeof response.data !== 'undefined') {
            response = response.data;
            if (response.message !== undefined) {
                msg = response.message;
            }
        }

        if (msg) {
            document.dispatchEvent(
                new CustomEvent( 'apbctAjaxBockAlert', {
                    bubbles: true,
                    detail: {message: msg},
                } ),
            );

            // Show the result by modal
            cleantalkModal.loaded = msg;
            cleantalkModal.open();

            if (+response.stop_script === 1) {
                window.stop();
                if (response.integration && response.integration === 'NEXForms') {
                    const btn = document.querySelector('form.submit-nex-form button.nex-submit');
                    if (btn) {
                        btn.disabled = true;
                        btn.style.opacity = '0.5';
                        btn.style.cursor = 'not-allowed';
                        btn.style.pointerEvents = 'none';
                        btn.style.backgroundColor = '#ccc';
                        btn.style.color = '#fff';
                    }
                    const successMessage = document.querySelector('div.nex_success_message');
                    if (successMessage) {
                        successMessage.style.display = 'none';
                    }
                }
                if (response.integration && response.integration === 'ElfsightForm') {
                    const docs = [document];
                    try {
                        document.querySelectorAll('iframe').forEach((f) => {
                            try {
                                if (f.contentDocument) docs.push(f.contentDocument);
                            } catch (e) {
                                /* same-origin only */
                            }
                        });
                    } catch (e) {
                        /* ignore */
                    }
                    for (const doc of docs) {
                        const elfsightContainer = doc.querySelector('[class*="elfsight-app"]');
                        if (elfsightContainer) {
                            const submitBtn =
                                elfsightContainer.querySelector('button[type="submit"]') ||
                                Array.from(elfsightContainer.querySelectorAll('button, [role="button"]'))
                                    .find((btn) =>
                                        btn.textContent.trim() === 'Submit' ||
                                        btn.getAttribute('aria-label') === 'Submit');
                            if (submitBtn) {
                                submitBtn.disabled = false;
                                submitBtn.removeAttribute('aria-busy');
                            }
                            const loaders = elfsightContainer.querySelectorAll('[class*="Loader__Spinner"]');
                            loaders.forEach((el) => {
                                el.style.display = 'none';
                            });
                            let errEl = elfsightContainer.querySelector('.apbct-elfsight-forbidden-msg');
                            if (!errEl) {
                                errEl = doc.createElement('div');
                                errEl.className = 'apbct-elfsight-forbidden-msg';
                                errEl.style.cssText =
                                    'margin-top:12px;padding:10px;color:#c0392b;font-size:14px;line-height:1.4;';
                                if (submitBtn) {
                                    submitBtn.insertAdjacentElement('afterend', errEl);
                                } else {
                                    elfsightContainer.appendChild(errEl);
                                }
                            }
                            errEl.textContent = msg;
                            errEl.style.display = '';
                            break;
                        }
                    }
                }
            }
        }
    }
}

/**
 * Base class for extracting visible fields from form plugins
 */
class ApbctVisibleFieldsExtractor {
    /**
     * Factory method to create appropriate extractor instance
     * @param {string} sourceSignAction - Action identifier
     * @return {ApbctVisibleFieldsExtractor|null}
     */
    static createExtractor(sourceSignAction) {
        switch (sourceSignAction) {
        case 'action=nf_ajax_submit':
            return new ApbctNinjaFormsVisibleFields();
        case 'action=mailpoet':
            return new ApbctMailpoetVisibleFields();
        default:
            return null;
        }
    }
    /**
     * Extracts visible fields string from form AJAX data
     * @param {string} ajaxData - AJAX form data
     * @return {string|false} Visible fields value or false if not found
     */
    extract(ajaxData) {
        if (!ajaxData || typeof ajaxData !== 'string') {
            return false;
        }

        try {
            ajaxData = decodeURIComponent(ajaxData);
        } catch (e) {
            return false;
        }

        const forms = document.querySelectorAll('form');
        const formIdFromAjax = this.getIdFromAjax(ajaxData);
        if (!formIdFromAjax) {
            return false;
        }

        for (let form of forms) {
            const container = this.findParentContainer(form);
            if (!container) {
                continue;
            }

            const formIdFromHtml = this.getIdFromHTML(container);
            if (formIdFromHtml !== formIdFromAjax) {
                continue;
            }

            const visibleFields = container.querySelector('input[id^=apbct_visible_fields_]');
            if (visibleFields?.value) {
                return visibleFields.value;
            }
        }

        return false;
    }

    /**
     * Override in child classes to define specific extraction patterns
     * @param {string} ajaxData - Decoded AJAX data string
     * @return {number|null} Form ID or null if not found
     */
    getIdFromAjax(ajaxData) {
        console.warn('getIdFromAjax must be implemented by child class');
        return null;
    }

    /**
     * Override in child classes to define container search logic
     * @param {HTMLElement} form - Form element to start search from
     * @return {HTMLElement|null} Container element or null
     */
    findParentContainer(form) {
        console.warn('findParentContainer must be implemented by child class');
        return null;
    }

    /**
     * Override in child classes to define ID extraction from HTML
     * @param {HTMLElement} container - Container element
     * @return {number|null} Form ID or null if not found
     */
    getIdFromHTML(container) {
        console.warn('getIdFromHTML must be implemented by child class');
        return null;
    }
}

/**
 * Ninja Forms specific implementation
 */
class ApbctNinjaFormsVisibleFields extends ApbctVisibleFieldsExtractor {
    /**
     * @inheritDoc
     */
    getIdFromAjax(ajaxData) {
        const regexes = [
            /"id"\s*:\s*"?(\d+)"/, // {"id":"2"} or {"id":2}
            /form_id\s*[:\s]*"?(\d+)"/,
            /nf-form-(\d+)/,
            /"id":(\d+)/, // Fallback for simple cases
        ];

        for (let regex of regexes) {
            const match = ajaxData.match(regex);
            if (match && match[1]) {
                return parseInt(match[1], 10);
            }
        }

        return null;
    }

    /**
     * @inheritDoc
     */
    findParentContainer(form) {
        let el = form;
        while (el && el !== document.body) {
            if (el.id && /^nf-form-\d+-cont$/.test(el.id)) {
                return el;
            }
            el = el.parentElement;
        }
        return null;
    }

    /**
     * @inheritDoc
     */
    getIdFromHTML(container) {
        const match = container.id.match(/^nf-form-(\d+)-cont$/);
        return match ? parseInt(match[1], 10) : null;
    }
}

/**
 * Mailpoet specific implementation
 */
class ApbctMailpoetVisibleFields extends ApbctVisibleFieldsExtractor {
    /**
     * @inheritDoc
     */
    getIdFromAjax(ajaxData) {
        const regexes = [
            /form_id\s*[:\s]*"?(\d+)"/,
            /data\[form_id\]=(\d+)/,
            /form_id=(\d+)/,
        ];

        for (let regex of regexes) {
            const match = ajaxData.match(regex);
            if (match && match[1]) {
                return parseInt(match[1], 10);
            }
        }

        return null;
    }

    /**
     * @inheritDoc
     */
    findParentContainer(form) {
        // Mailpoet uses the form itself as container
        return form;
    }

    /**
     * @inheritDoc
     */
    getIdFromHTML(container) {
        if (!container.action) {
            return null;
        }

        const formMatch = container.action.match(/mailpoet_subscription_form/);
        if (!formMatch) {
            return null;
        }

        const hiddenFieldWithID = container.querySelector('input[type="hidden"][name="data[form_id]"]');
        if (!hiddenFieldWithID || !hiddenFieldWithID.value) {
            return null;
        }

        return parseInt(hiddenFieldWithID.value, 10);
    }
}

/**
 * Additional function to calculate realpath of cleantalk's scripts
 * @return {*|null}
 */
function getApbctBasePath() {
    // Find apbct-public-bundle in scripts names
    const scripts = document.getElementsByTagName('script');

    for (let script of scripts) {
        if (script.src && script.src.includes('apbct-public-bundle')) {
            // Get path from `src` js
            const match = script.src.match(/^(.*\/js\/)/);
            if (match && match[1]) {
                return match[1]; // Path exists, return this
            }
        }
    }

    return null; // cleantalk's scripts not found :(
}

/**
 * Load any script into the DOM (i.e. `import()`)
 * @param {string} scriptAbsolutePath
 * @return {Promise<*|boolean>}
 */
async function apbctImportScript(scriptAbsolutePath) {
    // Check it this scripti already is in DOM
    const normalizedPath = scriptAbsolutePath.replace(/\/$/, ''); // Replace ending slashes
    const scripts = document.querySelectorAll('script[src]');
    for (const script of scripts) {
        const scriptSrc = script.src.replace(/\/$/, '');
        if (scriptSrc === normalizedPath) {
            // Script already loaded, skipping
            return true;
        }
    }
    return new Promise((resolve, reject) => {
        const script = document.createElement('script');

        script.src = scriptAbsolutePath;
        script.async = true;

        script.onload = function() {
            // Gathering data script loaded successfully
            resolve(true);
        };

        script.onerror = function() {
            // Failed to load Gathering data script from `scriptAbsolutePath`
            reject(new Error('Script loading failed: ' + scriptAbsolutePath));
        };

        document.head.appendChild(script);
    }).catch((error) => {
        // Gathering data script loading failed, continuing without it
        return false;
    });
}

let apbctReadyIsDone = false;

/**
 * Ready function
 */
// eslint-disable-next-line camelcase,require-jsdoc
async function apbct_ready() {
    // Some plugins dispatch a synthetic DOMContentLoaded, so the whole init must not run twice
    if (apbctReadyIsDone) {
        return;
    }
    apbctReadyIsDone = true;

    // Only set ct_checkjs if the key is actually provided (not on block pages)
    if (typeof ctPublic.ct_checkjs_key !== 'undefined' && ctPublic.ct_checkjs_key !== null) {
        apbctLocalStorage.set('ct_checkjs', ctPublic.ct_checkjs_key, true);
        ctSetCookie('ct_checkjs', ctPublic.ct_checkjs_key);
    }

    // Restore the ct_checkjs cookie before the form submit if it is missing
    if (ctPublicFunctions.data__cookies_type === 'native') {
        document.addEventListener('submit', function() {
            if (!ctGetCookie(ctPublicFunctions.cookiePrefix + 'ct_checkjs')) {
                const checkjsKey = apbctLocalStorage.get('ct_checkjs') || ctPublic.ct_checkjs_key;
                if (checkjsKey) {
                    ctSetCookie('ct_checkjs', checkjsKey);
                }
            }
        }, true);
    }

    new ApbctShowForbidden().prepareBlockForAjaxForms();

    // Try to get gathering if no worked bot-detector
    let gatheringLoaded = false;

    if (
        apbctLocalStorage.get('apbct_existing_visitor') && // Not for the first hit
        +ctPublic.bot_detector_enabled && // If Bot-Detector is active
        !apbctLocalStorage.get('bot_detector_event_token') && // and no `event_token` generated
        typeof ApbctGatheringData === 'undefined' // and no `gathering` loaded yet
    ) {
        const basePath = getApbctBasePath();
        if ( ! basePath ) {
            // We are here because NO any cleantalk bundle script are in frontend: Todo nothing
        } else {
            const gatheringScriptName = 'public-2-gathering-data.min.js';
            const gatheringFullPath = basePath + gatheringScriptName;
            gatheringLoaded = await apbctImportScript(gatheringFullPath);
        }
    }

    const handler = new ApbctHandler();
    handler.detectForcedAltCookiesForms();

    // Gathering data when bot detector is disabled
    if (
        ( ! +ctPublic.bot_detector_enabled || gatheringLoaded ) &&
        typeof ApbctGatheringData !== 'undefined'
    ) {
        const gatheringData = new ApbctGatheringData();
        gatheringData.setSessionId();
        gatheringData.writeReferrersToSessionStorage();
        gatheringData.setCookiesType();
        gatheringData.startFieldsListening();
        gatheringData.listenAutocomplete();
        gatheringData.gatheringTypoData();
    }
    // Always call initParams to set cookies and parameters
    if (typeof initParams === 'function') {
        try {
            initParams(gatheringLoaded);
        } catch (e) {
            console.log('initParams error:', e);
        }
    }

    setTimeout(function() {
        // Attach data when bot detector is enabled
        if (+ctPublic.bot_detector_enabled) {
            const eventTokenTransport = new ApbctEventTokenTransport();
            eventTokenTransport.attachEventTokenToMultipageGravityForms();
            eventTokenTransport.attachEventTokenToWoocommerceGetRequestAddToCart();
        }

        const attachData = new ApbctAttachData();

        // Attach data when bot detector is disabled or blocked
        if (!+ctPublic.bot_detector_enabled || gatheringLoaded) {
            attachData.attachHiddenFieldsToForms(gatheringLoaded);
        }

        for (let i = 0; i < document.forms.length; i++) {
            const form = document.forms[i];

            if (handler.excludeForm(form)) {
                continue;
            }

            attachData.attachVisibleFieldsToForm(form, i);

            handler.catchMain(form, i);
        }
    }, 1000);

    if (+ctPublic.settings__forms__search_test === 1) {
        handler.searchFormMiddleware();
    }

    handler.catchXmlHttpRequest();
    handler.catchFetchRequest();
    handler.catchIframeFetchRequest();
    handler.catchJqueryAjax();
    handler.catchWCRestRequestAsMiddleware();

    if (+ctPublic.bot_detector_enabled) {
        let lastStoredBotDetectorEventToken = null;
        window.addEventListener('botDetectorEventTokenUpdated', (event) => {
            const botDetectorEventToken = event.detail?.eventToken;
            if (botDetectorEventToken && botDetectorEventToken !== lastStoredBotDetectorEventToken) {
                ctSetCookie([
                    ['ct_bot_detector_event_token', botDetectorEventToken],
                ]);
                lastStoredBotDetectorEventToken = botDetectorEventToken;
            }
        });
    }

    if (ctPublic.settings__sfw__anti_crawler && +ctPublic.bot_detector_enabled) {
        handler.toolForAntiCrawlerCheckDuringBotDetector();
    }

    apbctLocalStorage.set('apbct_existing_visitor', 1);
}

const defaultSend = XMLHttpRequest.prototype.send;
let tokenCheckerIntervalId; // eslint-disable-line no-unused-vars

if (document.readyState !== 'loading') {
    apbct_ready();
} else {
    apbct_attach_event_handler(document, 'DOMContentLoaded', apbct_ready);
}

/**
 * Run cron jobs
 */
new ApbctHandler().cronFormsHandler(2000);
