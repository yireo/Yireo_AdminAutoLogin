# Require an explicit POST for development sign-in

- Date: 2026-12-23
- Status: Accepted

## Context
Opening a Magento admin URL should not establish an authenticated session. Development sign-in still needs to work without changing the configured user's password or Magento's two-factor requirements.

## Decision
Remove the general admin dispatch plugin. Render a separate development sign-in form on the existing admin login page. Its admin-area POST action validates Magento's form key before signing in. The action only handles initial authentication; subsequent admin pages still go through Magento's normal authorization and two-factor checks.

## Consequences
- Backward compatibility: opening an admin URL no longer signs in the configured user. Select **Sign in as development user** on the login page instead.
- Templates and layout: `adminhtml_auth_login.xml` adds `auth/development-sign-in.phtml` after the regular login form without replacing it.
- Configuration and DI: the existing developer-mode, deployment configuration and IP checks still apply; the admin dispatch plugin is removed.
- Behavior: successful sign-in redirects to the admin startup page. Account status checks, session regeneration and login logging are unchanged.

## Upgrade notes
Update browser automation to submit the development sign-in form instead of expecting admin navigation to authenticate.
