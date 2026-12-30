# Administrator guide

**Add someone.** Settings, Sign-in accounts, Add account. Give them the temporary password privately; it is shown once and lasts 7 days.

**Forgotten password.** Open the account and use Reset password. This signs the person out everywhere.

**Someone leaves.** Set the account to Disabled. Accounts are never deleted, because the history refers to them.

**Link a person to their member record.** On the account page, choose the member. Without it a member sees nothing of their own.

**Import old records.** Settings, Imports: upload the original first, then paste the CSV. Every row is tried against the normal rules. Nothing is saved until someone else approves the whole import.

**System status.** Look at it weekly. It shows the age of the last backup, the last restore test and the text reader.

**Auditor.** Must have a last day of access, which ends at midnight group time.

**Your own access.** You cannot change your own roles or status. Keep two administrators so each can help the other. If nobody can sign in, run `php web/cli/reset-password.php sign-in-name` on the server.

**Audit history.** "Check for tampering" confirms that no event was altered or removed. `php web/cli/audit-verify.php` does the same and can run from cron. If it reports a problem, stop entering records and tell the Chairman.

## Limits to know about

- An administrator can reset another person's password and so sign in as them. The reset is always in the audit history, which the Chairman can read. Choose administrators with this in mind.
- An administrator can give another account any role. Nobody can approve a record they prepared, but two accounts held by one person would defeat that rule. Review the list of accounts from time to time.
- Someone with full control of the server and `APP_KEY` could rebuild the audit history. Keep the key's copy with a second officer.
- There is no email or SMS, so password resets are done in person or by phone.
