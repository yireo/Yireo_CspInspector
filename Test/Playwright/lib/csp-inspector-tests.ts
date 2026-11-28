import {
    test,
    expect,
    configureCsp,
    uniquePath,
    openPage,
    getBrowserPolicies,
    inspect,
    inspectPolicy,
    runCli,
    isNonce,
    isHash,
    CspMode,
} from './csp-inspector';

const stableValues = (values: string[]) => values
    .filter(value => !isNonce(value) && !isHash(value))
    .sort();

function expectPolicyRows(rows: Array<{type: string, value: string}>, browserValues: string[]) {
    rows = rows.filter(row => row.value !== '');
    expect(rows.length).toBeGreaterThan(0);

    for (const row of rows) {
        if (isHash(row.value)) {
            expect(row.type, row.value).toBe('Hash');
        } else if (row.value.includes("'")) {
            expect(row.type, row.value).toBe('Generic');
        } else {
            expect(row.type, row.value).toBe('Domain');
        }
    }

    expect(stableValues(rows.map(row => row.value))).toEqual(stableValues(browserValues));
}

/**
 * Shared test cases for Luma and Hyva, comparing the CSP headers in the browser with the output of the CLI commands
 */
export function defineCspInspectorTests(theme: string) {
    const modes: Array<{mode: CspMode, label: string}> = [
        {mode: 'strict', label: 'Strict Mode'},
        {mode: 'report-only', label: 'Reporting Mode'},
    ];

    for (const {mode, label} of modes) {
        test(`csp:inspect reports the ${mode} policies of the homepage`, async function ({page, baseURL}) {
            await configureCsp(page, theme, mode);
            const path = uniquePath('');
            const browserPolicies = await getBrowserPolicies(await openPage(page, path), mode);

            const result = inspect(path);
            expect(new URL(result.url).host).toBe(new URL(baseURL!).host);
            expect(result.mode).toBe(label);
            expect(result.policies.sort()).toEqual(Object.keys(browserPolicies).sort());
        });

        test(`csp:inspect:policy reports the ${mode} script-src values of the homepage`, async function ({page}) {
            await configureCsp(page, theme, mode);
            const path = uniquePath('');
            const browserPolicies = await getBrowserPolicies(await openPage(page, path), mode);
            expect(browserPolicies['script-src'], 'script-src in browser').toBeDefined();

            expectPolicyRows(inspectPolicy('script-src', path), browserPolicies['script-src']);
        });
    }

    test('csp:inspect reports the homepage without a path', async function ({page, baseURL}) {
        await configureCsp(page, theme, 'strict');
        const browserPolicies = await getBrowserPolicies(await openPage(page, uniquePath('')), 'strict');

        const result = inspect();
        expect(new URL(result.url).host).toBe(new URL(baseURL!).host);
        expect(new URL(result.url).pathname).toMatch(/^\/(index\.php\/?)?$/);
        expect(result.mode).toBe('Strict Mode');
        expect(result.policies.sort()).toEqual(Object.keys(browserPolicies).sort());
    });

    test('csp:inspect reports the policies of a custom path', async function ({page}) {
        await configureCsp(page, theme, 'strict');
        const path = uniquePath('checkout/cart');
        const browserPolicies = await getBrowserPolicies(await openPage(page, path), 'strict');

        const result = inspect(path);
        expect(new URL(result.url).pathname).toBe('/checkout/cart');
        expect(result.mode).toBe('Strict Mode');
        expect(result.policies.sort()).toEqual(Object.keys(browserPolicies).sort());
    });

    test('csp:inspect reports the status and policies of a 404 page', async function ({page}) {
        await configureCsp(page, theme, 'strict');
        const path = uniquePath('csp-inspector-missing-page');
        const browserPolicies = await getBrowserPolicies(await openPage(page, path, 404), 'strict');

        const result = inspect(path);
        expect(result.status).toBe('404');
        expect(result.mode).toBe('Strict Mode');
        expect(result.policies.sort()).toEqual(Object.keys(browserPolicies).sort());
    });

    test('csp:inspect reports a redirect without following it', async function ({page}) {
        await configureCsp(page, theme, 'strict');

        const result = runCli('csp:inspect', uniquePath('customer/account'));
        expect(result.status, result.output).not.toBe(0);
        expect(result.output).toContain('redirects (HTTP 302)');
        expect(result.output).toContain('customer/account/login');
        expect(result.output).toContain('--follow-redirects');
    });

    test('csp:inspect follows a redirect with --follow-redirects', async function ({page}) {
        await configureCsp(page, theme, 'strict');
        const path = uniquePath('customer/account');
        const response = await openPage(page, path);
        expect(new URL(response.url()).pathname).toMatch(/^\/customer\/account\/login(\/|$)/);
        const browserPolicies = await getBrowserPolicies(response, 'strict');

        const result = inspect(path, '--follow-redirects');
        expect(new URL(result.url).pathname).toMatch(/^\/customer\/account\/login(\/|$)/);
        expect(result.mode).toBe('Strict Mode');
        expect(result.policies.sort()).toEqual(Object.keys(browserPolicies).sort());
    });

    test('csp:inspect:policy finds a policy case-insensitively', async function ({page}) {
        await configureCsp(page, theme, 'strict');
        const path = uniquePath('');

        const rows = inspectPolicy('SCRIPT-SRC', path).filter(row => !isNonce(row.value));
        expect(rows.length).toBeGreaterThan(0);
        expect(rows).toEqual(inspectPolicy('script-src', path).filter(row => !isNonce(row.value)));
    });

    test('csp:inspect:policy fails for an unknown policy', async function ({page}) {
        await configureCsp(page, theme, 'strict');
        const path = uniquePath('');

        const result = runCli('csp:inspect:policy', 'foo-src', path);
        expect(result.status).not.toBe(0);
        expect(result.output).toContain('Policy "foo-src" not found');
    });
}
