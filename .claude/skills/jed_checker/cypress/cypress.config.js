// Cypress project of the jed_checker skill (run with the globally installed cypress, no npm install needed).
// Results (JSON, screenshot) are written to the folder given in env.outDir, not into this folder.
module.exports = {
    e2e: {
        specPattern: 'jed_checker.cy.js',
        supportFile: false,
        fixturesFolder: false,
        video: false,
        screenshotOnRunFailure: true,
        trashAssetsBeforeRuns: false,
        viewportWidth: 1600,
        viewportHeight: 1200,
        defaultCommandTimeout: 30000,
        pageLoadTimeout: 120000,
    },
};
