INSERT INTO roles (role_name)
VALUES
    ('admin'),
    ('customer'),
    ('staff');

INSERT INTO permissions (permission_name)
VALUES
  ('dashboard.view'),

  ('user.view'),
  ('user.create'),
  ('user.update'),
  ('user.delete'),
  ('user.manage_roles'),

  ('account.view'),
  ('account.create'),
  ('account.update'),
  ('account.deactivate'),
  ('account.suspend'),

  ('transaction.view'),
  ('transaction.deposit'),
  ('transaction.withdraw'),
  ('transaction.transfer'),
  ('transaction.payment'),
  ('transaction.cancel'),

  ('report.view'),
  ('report.export'),

  ('system.manage_permissions');
