import {test, HYVA_THEME} from './lib/admin-auto-login';
import {defineAdminAutoLoginTests} from './lib/admin-auto-login-tests';

test.describe('Admin auto-login (Hyva)', function () {
    defineAdminAutoLoginTests(HYVA_THEME);
});
