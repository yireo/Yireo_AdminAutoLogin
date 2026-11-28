import {test, LUMA_THEME} from './lib/admin-auto-login';
import {defineAdminAutoLoginTests} from './lib/admin-auto-login-tests';

test.describe('Admin auto-login (Luma)', function () {
    defineAdminAutoLoginTests(LUMA_THEME);
});
