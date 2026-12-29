# Administrator guide

**Add someone.** Settings, Accounts, Add account. Give them the temporary password privately; it is shown once and lasts 7 days.

**Forgotten password.** Open the account and use Reset password. This signs the person out everywhere.

**Someone leaves.** Set the account to Disabled. Accounts are never deleted, because the history refers to them.

**Auditor.** Must have a last day of access, which ends at midnight group time.

**Your own access.** You cannot change your own roles or status. Keep two administrators so each can help the other. If nobody can sign in, run `php web/cli/reset-password.php sign-in-name` on the server.

**Audit history.** "Check for tampering" confirms that no event was altered or removed. `php web/cli/audit-verify.php` does the same and can run from cron. If it reports a problem, stop entering records and tell the Chairman.

## Limits to know about

- An administrator can reset another person's password and so sign in as them. The reset is always in the audit history, which the Chairman can read. Choose administrators with this in mind.
- An administrator can give another account any role. The rule that nobody approves their own financial record comes with Phase 4.
- Someone with full control of the server and `APP_KEY` could rebuild the audit history. Keep the key's copy with a second officer.
- There is no email or SMS, so password resets are done in person or by phone.
