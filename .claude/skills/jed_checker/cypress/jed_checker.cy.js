// Uploads an extension zip to the JED Checker component of a local Joomla site, runs all checks and
// writes the results to <outDir>/<zip name>.json (+ full page screenshot).
//
// env: site    = site folder under http://localhost/ (e.g. jed_checker5x)
//      zip     = absolute path of the zip (forward slashes)
//      outDir  = absolute folder for results (forward slashes)
//
// Result JSON: { status: 'ok' | 'login' | 'not_installed' | 'upload_failed', site, zip, url, messages, rules: [...] }

const site   = Cypress.env('site') || 'jed_checker5x';
const zip    = Cypress.env('zip');
const outDir = Cypress.env('outDir');
const url    = `http://localhost/${site}/administrator/index.php?option=com_jedchecker`;

const zipName    = zip.split('/').pop();
const resultFile = `${outDir}/${zipName}.json`;
const shotName   = `${zipName}`;

const CHECK_BUTTON = 'joomla-toolbar-button[task="check"] button, joomla-toolbar-button[task="check"]';
const CLEAR_BUTTON = 'joomla-toolbar-button[task="uploads.clear"] button, joomla-toolbar-button[task="uploads.clear"]';

/** Joomla system messages (joomla-alert) of the current page. */
const systemMessages = ($body) =>
    [...$body.find('joomla-alert, #system-message-container .alert')]
        .map(el => ({ type: el.getAttribute('type') || el.className, text: el.innerText.trim() }))
        .filter(m => m.text !== '');

const writeResult = (status, extra = {}) =>
    cy.writeFile(resultFile, { status, site, zip, url, time: new Date().toISOString(), ...extra });

/** Collects all rules with badge counts and the detail texts of their result panes. */
const collectRules = ($body) =>
    [...$body.find('.jedchecker-results [role="tablist"] a.list-group-item')].map(item => {
        const rule  = item.id.replace(/^jed-/, '');
        const badge = (cls) => (item.querySelector(`.badge.${cls}`)?.textContent || '').trim();
        const pane  = $body.find(`#police-check-result-${rule}`)[0];
        const alerts = pane ? [...pane.querySelectorAll('.alert')] : [];
        const kind  = (el) => ['danger', 'warning', 'secondary', 'info', 'success']
            .find(k => el.classList.contains(`alert-${k}`)) || 'other';

        return {
            rule,
            title:   item.childNodes[0].textContent.trim(),
            errors:  badge('bg-danger'),
            warnings: badge('bg-warning'),
            compat:  badge('bg-secondary'),
            info:    badge('bg-info'),
            success: !item.querySelector('.badge.bg-success').classList.contains('hidden'),
            details: alerts.map(el => ({ type: kind(el), text: el.innerText.trim() })),
            // text outside alerts, e.g. fetch errors written by script.js
            other:   alerts.length === 0 && pane ? pane.innerText.trim() : '',
        };
    });

// Login data from the user environment: CYPRESS_JED_USER, CYPRESS_JED_PASSWORD (never stored in the repo)
const loginUser     = Cypress.env('JED_USER');
const loginPassword = Cypress.env('JED_PASSWORD');

const isLoginPage = ($body) => $body.find('#form-login, input[name="username"]').length > 0;

/** Fills the Joomla administrator login form, the password is not logged. */
const login = () => {
    cy.get('#mod-login-username').clear().type(loginUser, { log: false });
    cy.get('#mod-login-password').clear().type(loginPassword, { log: false });
    cy.get('#btn-login-submit').click();

    // wait for the next page: the component, or the login page again with an error message
    cy.get('body', { timeout: 60000 }).should($b => {
        const next = !isLoginPage($b) || systemMessages($b).length > 0;
        expect(next, 'page after login').to.be.true;
    });
};

describe('JED Checker', () => {
    it(`checks ${zipName} on ${site}`, () => {
        cy.visit(url, { failOnStatusCode: false });

        // 0. Login page: log in with the credentials from the environment, if there are any
        cy.get('body').then($body => {
            if (isLoginPage($body) && loginUser && loginPassword) {
                login();
            }
        });

        cy.get('body').then($body => {
            // 1. (Still) login page instead of the component?
            if (isLoginPage($body)) {
                writeResult(loginUser && loginPassword ? 'login_failed' : 'login', {
                    messages: systemMessages($body),
                    credentialsGiven: Boolean(loginUser && loginPassword),
                });
                return;
            }

            // 2. Component not installed (Joomla error page, no #jedchecker)
            if ($body.find('#jedchecker').length === 0) {
                writeResult('not_installed', { title: $body.find('title').text(), messages: systemMessages($body) });
                return;
            }

            // 3. Leftover upload from an earlier run: Clear first
            if ($body.find(CLEAR_BUTTON).length) {
                cy.get(CLEAR_BUTTON).first().click();
                cy.get(CLEAR_BUTTON).should('not.exist');
            }

            // 4. Drag and drop the zip onto the file input, submit (page reloads)
            cy.get('#extension').selectFile(zip, { action: 'drag-drop' });
            cy.get('#extension-upload').click();

            cy.get('body', { timeout: 120000 }).should($b => {
                // wait for the reload: Check button or an error message
                const ready = $b.find(CHECK_BUTTON).length > 0 || systemMessages($b).length > 0;
                expect(ready, 'upload finished').to.be.true;
            }).then($b => {
                if ($b.find(CHECK_BUTTON).length === 0) {
                    writeResult('upload_failed', { messages: systemMessages($b) });
                    return;
                }

                const uploadMessages = systemMessages($b);

                // 5. Run the checks, wait until no rule shows its spinner any more
                cy.get(CHECK_BUTTON).first().click();
                cy.get('.jedchecker-results [role="tablist"] a.list-group-item').should('have.length.greaterThan', 0);
                cy.get('.jedchecker-results [role="tablist"] .spinner-border:not(.hidden)', { timeout: 300000 })
                    .should('not.exist');

                // 6. Collect results, screenshot
                cy.get('body').then($done => {
                    const rules = collectRules($done);
                    writeResult('ok', { messages: uploadMessages, rules });
                });
                cy.screenshot(shotName, { capture: 'fullPage', overwrite: true });
            });
        });
    });
});
