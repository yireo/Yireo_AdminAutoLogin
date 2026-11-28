# The Playwright tests need the fixture module Yireo_AdminAutoLoginTestFixture, which changes the auto-login settings in app/etc/env.php
case "${GITHUB_JOB:-$CI_JOB_NAME}" in playwright*)
  composer config repositories.local-source path /tmp/magento/package-source
  composer config repositories.local-source-fixture path /tmp/magento/package-source/Fixture/AdminAutoLoginTestFixture
  composer require -n -- yireo/magento2-admin-auto-login:@dev yireo/magento2-admin-auto-login-test-fixture:@dev
  ;;
esac
