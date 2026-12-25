# Configuration and upgrades

[Return to the project](../README.md)

## Database privileges

After an administrator imports the schema, create a dedicated runtime account. Replace the placeholder in a private MySQL session. Set the corresponding DB_USER and DB_PASS in the PHP process.

```sql
CREATE USER 'uefbms_app'@'localhost' IDENTIFIED BY '<choose a private password>';
GRANT SELECT, INSERT, UPDATE ON uefbms.users TO 'uefbms_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON uefbms.facilities TO 'uefbms_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON uefbms.event_requests TO 'uefbms_app'@'localhost';
GRANT SELECT, INSERT ON uefbms.approval_history TO 'uefbms_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON uefbms.notifications TO 'uefbms_app'@'localhost';
```

For a Unix socket, set DB_SOCKET. Use InnoDB and a synchronized clock. Set the Apache document root to the public directory. The project root includes an additional access rule for Apache installations that support mod_rewrite and AllowOverride.

## Authenticator setup

Set UEFBMS_KEY_FILE to a private file containing exactly 32 random bytes. Retain the same file across upgrades and back it up separately from the database. Replacing it prevents decryption of enrolled authenticator secrets. The fallback path is two directories above the application.

Under **Profile & security**, verify the current password, scan the QR code and confirm a six-digit code within ten minutes. Save the ten backup codes when shown. Each works once. Generating replacements revokes the previous set.

## Password reset

Configure PHP mail delivery and set UEFBMS_MAIL_FROM to a valid sender. Verify delivery before enabling access for others. Codes expire after 15 minutes. Password resets invalidate other sessions and preserve 2FA.

Without a sender, the original Windows development installation at `D:\xampp\htdocs\UEFBMS` writes loopback test messages to `D:\xampp\uefbms-outbox`. Keep this folder private. Other installations require working mail delivery.

## Existing installations

Back up the database before upgrading. Apply only the migrations for missing fields, in this order. Fresh installs already contain them.

| Missing field or table | Script |
| --- | --- |
| users.totp_secret | [Authenticator](../account-migration.sql) |
| users.backup_hashes | [Recovery](../recovery-migration.sql) |
| event_requests.blocked_by | [Reopening](../reopen-migration.sql) |
| notifications | [Notifications](../notifications-migration.sql) |

Existing users may need to sign in again. Demo accounts are optional and belong only in disposable databases. Never import demo.sql over an existing installation.
