/**
 * Attach visibility using the field paths in Elementor's serialized request.
 * @param {FormData} body
 * @return {void}
 */
export function attachElementorAtomicVisibleFields(body) {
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
            const fields = isElementorAtomicFieldVisible(field) ? visible : invisible;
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
function isElementorAtomicFieldVisible(field) {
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
