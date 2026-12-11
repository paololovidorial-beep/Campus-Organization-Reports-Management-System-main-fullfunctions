# OrgTrack – Final Manual Acceptance Testing Guide

## Document Purpose

This guide completes the remaining recipient, browser, and role-based acceptance checks. It does not change application code or database records.

## Verification Status

| Verification type | Status |
|---|---|
| Automated verification | 410 tests passed, 2549 assertions, 0 failures |
| Database integrity verification | Passed; singleton active-year guard migration applied |
| Administrative browser verification | Passed for User, Academic Year, and Assignment Management |
| SMTP transport test | Passed; a test message was sent through configured SMTP |
| Manual recipient verification | Required; not yet performed in a designated mailbox |
| Cross-role manual browser verification | Required; not yet performed with four separate credentials |

## Safety Rules

- Use only designated test accounts and test mailboxes.
- Never record passwords or invitation/reset tokens in this document or in GitHub.
- Do not use production or personal accounts.
- Do not reset or truncate the database.
- Do not delete existing records.
- Do not modify `.env`.
- Do not create or use public registration.
- Record only pass/fail, timestamps, screenshots, and redacted URLs.
- Password changes and account deactivation should use test accounts only.

## Required Test Accounts

Prepare these accounts before testing. Store credentials only in an approved password manager.

| Account | Role | Required assignment | Designated test email |
|---|---|---|---|
| TA-ADMIN | OSDW Head/Admin | None | `[DESIGNATED_ADMIN_TEST_EMAIL]` |
| TA-DEAN | Dean | One active test college | `[DESIGNATED_DEAN_TEST_EMAIL]` |
| TA-ADVISER | Organization Adviser | One designated test organization | `[DESIGNATED_ADVISER_TEST_EMAIL]` |
| TA-SECRETARY | Organization Secretary | One designated test organization | `[DESIGNATED_SECRETARY_TEST_EMAIL]` |
| TA-INVITEE | Pending test user | One designated role and assignment | `[DESIGNATED_INVITEE_TEST_EMAIL]` |
| TA-RESET | Active test user | Existing active test assignment | `[DESIGNATED_RESET_TEST_EMAIL]` |

Suggested test organization and college:

- Use an existing test organization or an organization created only for acceptance testing.
- Use an existing test college or one existing official college.
- Use the currently active academic year.

## Account Invitation Test

### Preconditions

- TA-ADMIN can log in.
- SMTP delivery is enabled.
- TA-INVITEE email inbox is accessible to the tester.
- One active academic year is configured.
- One test organization or college is available.

### Steps

1. Sign in as TA-ADMIN.
2. Open **Users** from the administrator sidebar.
3. Select **Create User** or **Create New Account**.
4. Enter:
   - Full name: `Acceptance Invitation User`
   - Institutional email: `TA-INVITEE` address
   - A role other than Admin
   - The role-required organization or college
   - The active academic year
5. Submit the form.

Expected result:

- The account is created with **Pending Invitation** status.
- No plaintext password is displayed or emailed.
- A secure activation email is sent.
- The previous invitation workflow is not bypassed.

6. Open TA-INVITEE mailbox.
7. Confirm the email has the OrgTrack invitation subject.
8. Confirm it identifies the recipient, role, assignment, academic year, and expiration.
9. Open the activation link in a private browser session.
10. Enter a strong password and confirm it.
11. Submit activation.

Expected result:

- The password is accepted.
- The account becomes **Active**.
- The invitation token is consumed.
- The activation link redirects to login.

12. Log in as TA-INVITEE using the new password.

Expected result:

- Login succeeds.
- The recipient sees only the dashboard and navigation allowed for their role.

13. Reopen the original activation link in a new private session.

Expected result:

- The link is rejected as expired, reused, or invalid.
- No account or password state is changed.

### Evidence to record

- Browser screenshot of pending status.
- Redacted screenshot or saved copy of invitation email metadata.
- Activation confirmation.
- Successful login screenshot.
- Reused-link rejection result.

## Password Reset Test

### Preconditions

- TA-RESET is active and can receive email.
- The test password is known only to the tester.

### Steps

1. Sign out of all test accounts.
2. Open the login page.
3. Select **Forgot password**.
4. Enter the TA-RESET email address.
5. Submit the request.

Expected result:

- A neutral success response is shown.
- A password-reset email is sent when the account exists.
- No account existence or secret token is exposed in the browser response.

6. Open the TA-RESET mailbox.
7. Open the reset link in a private browser session.
8. Enter a strong new password and confirmation.
9. Submit the reset form.

Expected result:

- The password changes successfully.
- The user can log in with the new password.
- The previous password no longer logs in.

10. Reopen the original reset link.

Expected result:

- The reset link is rejected after use.
- The account remains correctly configured.

11. If testing expiration, leave a reset link unused until its expiration time and open it afterward.

Expected result:

- The expired reset link is rejected.
- No password is changed.

### Evidence to record

- Reset-request confirmation.
- Redacted email metadata.
- Successful reset confirmation.
- Successful login with the new password.
- Reused or expired-link rejection.

## Role-Based Manual Testing

Use one separate browser session or private window for each role.

### A. OSDW Head – TA-ADMIN

Test:

- Admin dashboard loads.
- User Management loads.
- Account creation, edit, resend, deactivate, reactivate, and suspend controls are available only where appropriate.
- Academic Year Management loads.
- Assignment Management loads.
- Organization and college directories load.
- GPOA and activity administration load.
- User cannot gain direct access through a lower-role URL in a separate session.

Expected result:

- Full administrative access is allowed only for TA-ADMIN.
- Direct URLs are restricted by server-side middleware.
- Existing historical records remain unchanged.

### B. Dean – TA-DEAN

Test:

- Dean dashboard loads.
- College-specific information loads.
- Organizations associated with TA-DEAN's assigned college are visible.
- Other colleges are not visible.
- Dean review actions work only for assigned records.
- Organization private records outside the assigned college cannot be opened directly.
- GPOA, activity, attendance, and report access are limited to the authorized scope.

Expected result:

- College-level isolation is enforced.
- Unauthorized direct URLs return appropriate forbidden/not-found behavior.

### C. Organization Adviser – TA-ADVISER

Test:

- Adviser dashboard loads.
- Assigned organization submissions are visible.
- GPOA, activity requests, attendance, and reports can be reviewed only for the assigned organization.
- Another organization cannot be opened through direct URLs or manipulated form submissions.
- Adviser approval/revision actions function only within existing workflow rules.

Expected result:

- Organization-level isolation is enforced.
- No cross-organization private document access is possible.

### D. Organization Secretary – TA-SECRETARY

Test:

- Secretary dashboard loads.
- GPOA creation, editing, and submission are available for the assigned organization.
- Activity requests and accomplishment reports are available.
- Attendance and document uploads work.
- The Secretary cannot open another organization's GPOA or document URL.
- The Secretary cannot access the admin dashboard or assignment pages.

Expected result:

- Secretary access is limited to its assigned organization and supported workflow actions.
- Unauthorized admin or cross-organization URLs are rejected.

## Closed Academic-Year Test

### Preconditions

- TA-ADMIN is signed in.
- There is at least one active academic year.
- There is at least one closed academic year.
- Existing historical assignments are recorded for reference.

### Steps

1. Open **Assignments**.
2. Record the current organization assignment history.
3. Record the current college Dean assignment history.
4. Attempt to submit the assignment form with a closed academic year.
5. Repeat through a direct manipulated HTTP/form request if authorization testing is available.

Expected result:

- The closed year is absent from the normal active-year dropdown.
- The server rejects a manipulated closed-year value.
- No assignment record is created or changed.
- Existing historical assignments remain intact.

## Desktop and Mobile Browser Checklist

Test each page at desktop and mobile width:

- Login
- User Management
- Account creation/edit
- Academic Year Management
- Assignment Management
- Secretary organization dashboard
- Adviser/Dean review dashboards

Expected result:

- No horizontal page overflow.
- Navigation remains usable.
- Forms stack correctly on mobile.
- Buttons are touch-friendly.
- Status labels remain readable.
- Sensitive actions use confirmations.

## Regression Acceptance Checklist

| Feature | Manual result |
|---|---|
| Login and logout | Pass/Fail/Not Verified |
| Password reset | Pass/Fail/Not Verified |
| Invitation activation | Pass/Fail/Not Verified |
| Account status transitions | Pass/Fail/Not Verified |
| GPOA creation and submission | Pass/Fail/Not Verified |
| Adviser review | Pass/Fail/Not Verified |
| Dean review | Pass/Fail/Not Verified |
| OSDW review | Pass/Fail/Not Verified |
| Activity request | Pass/Fail/Not Verified |
| Attendance upload | Pass/Fail/Not Verified |
| Accomplishment report | Pass/Fail/Not Verified |
| Document preview/download | Pass/Fail/Not Verified |
| Organization isolation | Pass/Fail/Not Verified |
| College isolation | Pass/Fail/Not Verified |
| Notifications | Pass/Fail/Not Verified |
| Reports and exports | Pass/Fail/Not Verified |

## Evidence Log Template

Use one entry per test session:

```text
Test ID:
Date/time:
Tester:
Role/account alias:
Browser and viewport:
Mail mailbox:
Preconditions:
Steps executed:
Result: PASSED / FAILED / NOT VERIFIED
Evidence: Screenshot filename or secure ticket reference
Notes:
``` 

Do not paste:

- Passwords
- Invitation links
- Reset links
- SMTP credentials
- API keys
- Session cookies
- CSRF tokens

## Final Acceptance Recommendation

Manual acceptance is complete only when all designated test accounts receive and process real emails, all role browser sessions pass isolation checks, and no closed-year or reused-token action succeeds.
