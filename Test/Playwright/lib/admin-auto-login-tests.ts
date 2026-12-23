import {Page} from '@playwright/test';
import {
    test,
    expect,
    acquireLock,
    releaseLock,
    configureThemeAndUser,
    configureAutoLogin,
    resetAutoLogin,
    enabledSettings,
    openAdmin,
    expectLoginForm,
    expectLoggedIn,
    login,
    FixtureState,
    ADMIN_USER,
    LUMA_THEME,
} from './admin-auto-login';

const DISALLOWED_IP = '192.0.2.10';
const developmentSignIn = '#yireo-development-sign-in button';

async function submitDevelopmentSignIn(page: Page) {
    await page.locator(developmentSignIn).click();
}

async function expectDevelopmentSignIn(page: Page, state: FixtureState) {
    await expectLoginForm(page);
    if (state.mode === 'developer') {
        await submitDevelopmentSignIn(page);
        await expectLoggedIn(page, state);
        return;
    }

    await expect(page.locator(developmentSignIn)).toHaveCount(0);
}

/**
 * Shared test cases for Luma and Hyva, so both themes are covered with the very same assertions
 */
export function defineAdminAutoLoginTests(theme: string) {
    test.describe.configure({mode: 'serial'});

    let state: FixtureState;

    test.beforeEach(async function ({page}) {
        await acquireLock();
        await configureThemeAndUser(page, theme);
        state = await resetAutoLogin(page);
    });

    test.afterEach(async function ({page}) {
        try {
            await resetAutoLogin(page);
        } finally {
            releaseLock();
        }
    });

    test('signs in the configured admin only after confirmation and only in developer mode', async function ({page}) {
        state = await configureAutoLogin(page, enabledSettings());
        await openAdmin(page, state);
        await expectDevelopmentSignIn(page, state);
    });

    test('requires confirmation when opening a deep link without a session', async function ({page}) {
        test.skip(state.mode !== 'developer', 'Auto-login only happens in developer mode');

        state = await configureAutoLogin(page, enabledSettings());
        await openAdmin(page, state, 'catalog/product/');
        await expectDevelopmentSignIn(page, state);
        expect(new URL(page.url()).pathname).toContain('/' + state.admin_path + '/');
    });

    test('stays signed out until development sign-in is confirmed again', async function ({page}) {
        test.skip(state.mode !== 'developer', 'Auto-login only happens in developer mode');
        test.skip(state.two_factor_auth, 'Two-Factor Authentication blocks the Admin Panel');

        state = await configureAutoLogin(page, enabledSettings());
        await openAdmin(page, state);
        await expectDevelopmentSignIn(page, state);

        const signOutUrl = await page.locator('a.account-signout').getAttribute('href');
        expect(signOutUrl, 'Sign out link').toBeTruthy();
        await page.goto(signOutUrl!);
        await expectDevelopmentSignIn(page, state);
    });

    test('does not log in on the login page itself', async function ({page}) {
        state = await configureAutoLogin(page, enabledSettings());
        await openAdmin(page, state, 'admin/auth/login/');
        await expectLoginForm(page);
    });

    for (const enabled of [undefined, '1', 1, false]) {
        test(`does not log in when enabled is ${JSON.stringify(enabled) ?? 'missing'}`, async function ({page}) {
            state = await configureAutoLogin(page, {username: ADMIN_USER.username, ...(enabled === undefined ? {} : {enabled})});
            await openAdmin(page, state);
            await expectLoginForm(page);
            await expect(page.locator(developmentSignIn)).toHaveCount(0);
        });
    }

    test('logs in when the client IP is allowed explicitly', async function ({page}) {
        state = await configureAutoLogin(page, enabledSettings({allowed_ips: [state.remote_address]}));
        await openAdmin(page, state);
        await expectDevelopmentSignIn(page, state);
    });

    test('does not log in from a disallowed IP, even with a spoofed X-Forwarded-For header', async function ({page}) {
        state = await configureAutoLogin(page, enabledSettings({allowed_ips: [DISALLOWED_IP]}));
        await openAdmin(page, state);
        await expectLoginForm(page);

        await page.context().clearCookies();
        await page.setExtraHTTPHeaders({'X-Forwarded-For': DISALLOWED_IP, 'X-Real-IP': DISALLOWED_IP});
        await openAdmin(page, state);
        if (state.mode === 'developer') {
            await submitDevelopmentSignIn(page);
        }
        await expectLoginForm(page);
    });

    test('does not log in when the allowed IPs are empty', async function ({page}) {
        state = await configureAutoLogin(page, enabledSettings({allowed_ips: []}));
        await openAdmin(page, state);
        if (state.mode === 'developer') {
            await submitDevelopmentSignIn(page);
        }
        await expectLoginForm(page);
    });

    test('does not log in an unknown user', async function ({page}) {
        state = await configureAutoLogin(page, enabledSettings({username: 'adminautologin_unknown'}));
        await openAdmin(page, state);
        if (state.mode === 'developer') {
            await submitDevelopmentSignIn(page);
        }
        await expectLoginForm(page);
    });

    test('does not log in an inactive user', async function ({page}) {
        state = await configureAutoLogin(page, enabledSettings(), {is_active: false});
        await openAdmin(page, state);
        if (state.mode === 'developer') {
            await submitDevelopmentSignIn(page);
        }
        await expectLoginForm(page);
    });

    test('does not log in a locked user', async function ({page}) {
        state = await configureAutoLogin(page, enabledSettings(), {locked: true});
        await openAdmin(page, state);
        if (state.mode === 'developer') {
            await submitDevelopmentSignIn(page);
        }
        await expectLoginForm(page);
    });

    test('still allows a regular login when auto-login is disabled', async function ({page}) {
        test.skip(state.two_factor_auth, 'Two-Factor Authentication blocks the Admin Panel');

        await openAdmin(page, state);
        await expectLoginForm(page);
        await login(page);
        await expectLoggedIn(page, state);
    });

    test('does not affect the storefront', async function ({page, context}) {
        state = await configureAutoLogin(page, enabledSettings());
        const response = await page.goto('/?adminautologin=' + Date.now());
        expect(response?.status(), 'Homepage status').toBe(200);

        const requireJs = page.locator('script[src*="requirejs/require"]');
        if (theme === LUMA_THEME) {
            await expect(requireJs, 'Luma loads RequireJS').not.toHaveCount(0);
        } else {
            await expect(requireJs, 'Hyva does not load RequireJS').toHaveCount(0);
        }

        const cookieNames = (await context.cookies()).map(cookie => cookie.name);
        expect(cookieNames, 'Admin session cookie on the storefront').not.toContain('admin');
        await expect(page.locator('.admin-user-account-text')).toHaveCount(0);
    });
}
