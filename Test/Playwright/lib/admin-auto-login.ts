import {test, expect, Page, Response} from '@playwright/test';
import {mkdirSync, rmSync, statSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join} from 'node:path';

export {test, expect};

export const HYVA_THEME = 'Hyva/default-csp';
export const LUMA_THEME = 'Magento/luma';

export type AutoLoginSettings = Record<string, unknown> | null;

export type TestUserState = {
    is_active?: boolean;
    locked?: boolean;
};

export type FixtureState = {
    mode: string;
    admin_path: string;
    remote_address: string;
    two_factor_auth: boolean;
};

export const ADMIN_USER = {
    username: 'adminautologin_admin',
    password: process.env.ADMINAUTOLOGIN_ADMIN_PASSWORD || 'AutoL0gin-Test-123!',
    email: 'adminautologin_admin@example.com',
    firstname: 'AdminAutoLogin',
    lastname: 'Test',
    resources: [
        'Magento_Backend::admin',
        'Magento_Backend::dashboard',
        'Magento_Catalog::catalog',
        'Magento_Catalog::catalog_inventory',
        'Magento_Catalog::products',
    ],
};

const token = () => process.env.TEST_TOKEN ?? '';
const lockDir = join(tmpdir(), 'yireo-admin-auto-login-playwright.lock');
const staleLockMs = 5 * 60 * 1000;

async function postJson(page: Page, url: string, payload: Record<string, unknown>) {
    const response = await page.request.post(url + '?token=' + encodeURIComponent(token()), {
        form: {config: JSON.stringify(payload)},
    });

    const body = await response.text();
    let data: any;
    try {
        data = JSON.parse(body);
    } catch (error) {
        throw new Error(`${url} returned no JSON (status ${response.status()}): ${body.slice(0, 500)}`);
    }

    if (data.error) {
        throw new Error(`${url} error: ${data.error}`);
    }

    return data;
}

/**
 * The auto-login settings live in app/etc/env.php, which is shared by all tests, so Luma and Hyva tests
 * running in different workers must never overlap
 */
export async function acquireLock(): Promise<void> {
    const deadline = Date.now() + 120000;
    while (true) {
        try {
            mkdirSync(lockDir);
            return;
        } catch (error: any) {
            if (error.code !== 'EEXIST') {
                throw error;
            }
        }

        try {
            if (Date.now() - statSync(lockDir).mtimeMs > staleLockMs) {
                rmSync(lockDir, {recursive: true, force: true});
                continue;
            }
        } catch (error) {
            continue;
        }

        if (Date.now() > deadline) {
            throw new Error(`Could not acquire lock ${lockDir}`);
        }

        await new Promise(resolve => setTimeout(resolve, 250));
    }
}

export function releaseLock(): void {
    rmSync(lockDir, {recursive: true, force: true});
}

/**
 * Configure the theme and (re)create the test admin user with the Loki_FunctionalTests configure endpoint
 */
export async function configureThemeAndUser(page: Page, theme: string) {
    const data = await postJson(page, '/loki_functional_tests/index/configure', {theme, adminUser: ADMIN_USER});
    const themeErrors: string[] = data.result?.theme?.errors ?? [];
    test.skip(themeErrors.some(error => error.includes('not found')), `Theme "${theme}" is not installed`);
    expect(themeErrors, 'Configure theme errors').toEqual([]);

    const userErrors: string[] = (data.result?.adminUser ?? []).flatMap((result: any) => result.errors ?? []);
    expect(userErrors, 'Configure admin user errors').toEqual([]);
}

/**
 * Write the yireo_admin_autologin section of app/etc/env.php (or remove it with null) and reset the test admin user
 */
export async function configureAutoLogin(
    page: Page,
    autologin: AutoLoginSettings,
    user: TestUserState = {}
): Promise<FixtureState> {
    const data = await postJson(page, '/adminautologin_test/index/configure', {
        autologin,
        user: {username: ADMIN_USER.username, is_active: true, locked: false, ...user},
    });
    expect(data.mode, 'Fixture module Yireo_AdminAutoLoginTestFixture is installed').toBeTruthy();

    return data as FixtureState;
}

export async function resetAutoLogin(page: Page): Promise<FixtureState> {
    return configureAutoLogin(page, null);
}

export function enabledSettings(settings: Record<string, unknown> = {}) {
    return {enabled: true, username: ADMIN_USER.username, ...settings};
}

export async function openAdmin(page: Page, state: FixtureState, path: string = ''): Promise<Response> {
    const response = await page.goto('/' + state.admin_path + '/' + path);
    expect(response, 'Admin response').not.toBeNull();
    expect(response!.status(), 'Admin status').toBeLessThan(500);

    return response!;
}

export async function expectLoginForm(page: Page) {
    await expect(page.locator('#login-form #username'), 'Admin login form').toBeVisible();
    await expect(page.locator('.admin-user-account-text')).toHaveCount(0);
}

export async function expectLoggedIn(page: Page, state: FixtureState) {
    await expect(page.locator('#login-form')).toHaveCount(0);
    if (state.two_factor_auth) {
        return;
    }

    await expect(page.locator('.admin-user-account-text').first()).toHaveText(ADMIN_USER.username);
}

export async function login(page: Page) {
    await page.locator('#username').fill(ADMIN_USER.username);
    await page.locator('#login').fill(ADMIN_USER.password);
    await page.locator('.action-login').click();
    await page.waitForLoadState('load');
}
