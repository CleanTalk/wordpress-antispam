/**
 * Imports the external forms protection as a separate chunk and starts it, if the setting is enabled.
 * The `apbctForceProtectionDecoded` listener is added right away, so the event is not missed while the chunk loads.
 */
export function initExternalForms() {
    if (!+ctPublic.settings__forms__check_external) {
        return;
    }

    const externalForms = importExternalForms();

    externalForms.then(startExternalForms);

    // Force protection can restore a form after the initial external-form scan.
    document.addEventListener('apbctForceProtectionDecoded', () => {
        externalForms.then((module) => {
            if (module) {
                module.ctProtectExternal();
            }
        });
    });
}

/**
 * @param {object|null} externalForms imported module
 */
function startExternalForms(externalForms) {
    if (!externalForms) {
        return;
    }
    externalForms.startExternalForms();
}

/**
 * @return {Promise<object|null>}
 */
async function importExternalForms() {
    try {
        return await import(/* webpackChunkName: "apbct_external_forms" */ './functions/externalForms');
    } catch (e) {
        return null;
    }
}
