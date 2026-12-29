INSERT INTO audit_chain_head (id, last_event_id, last_hash) VALUES (1, 0, REPEAT('0', 64));

INSERT INTO group_settings (id, group_name, timezone, currency, meeting_day, meeting_time)
VALUES (1, 'Unity Growth Group', 'Africa/Kampala', 'UGX', 1, '18:00:00');

INSERT INTO roles (code, name, description, requires_expiry, is_protected, sort_order) VALUES
('system_admin', 'System administrator', 'Manages accounts, roles and settings. Cannot approve financial records.', 0, 1, 10),
('chairman', 'Chairman', 'Reviews records, resolutions and corrections.', 0, 0, 20),
('treasurer', 'Treasurer', 'Prepares contribution, receipt and expense records for review.', 0, 0, 30),
('secretary', 'Secretary', 'Keeps attendance, minutes, documents and activities.', 0, 0, 40),
('member', 'Member', 'Sees their own records and what the group publishes to members.', 0, 0, 50),
('auditor', 'Auditor', 'Reads authorized evidence until a set date. Cannot change anything.', 1, 0, 60);

INSERT INTO permissions (code, module, description) VALUES
('dashboard.view', 'Overview', 'Open the overview'),
('settings.view', 'Settings', 'See the group settings'),
('settings.manage', 'Settings', 'Change the group settings'),
('users.view', 'Accounts', 'See user accounts and their roles'),
('users.manage', 'Accounts', 'Create accounts, assign roles, reset passwords and disable accounts'),
('roles.view', 'Accounts', 'See what each role may do'),
('roles.manage', 'Accounts', 'Change what each role may do'),
('audit.view', 'Audit', 'Read the audit history'),
('health.view', 'System', 'See the technical status of the system');

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.code = 'system_admin'
   OR p.code = 'dashboard.view'
   OR (p.code = 'settings.view' AND r.code IN ('chairman', 'treasurer', 'secretary', 'auditor'))
   OR (p.code IN ('users.view', 'roles.view') AND r.code IN ('chairman', 'auditor'))
   OR (p.code = 'audit.view' AND r.code IN ('chairman', 'auditor'));
