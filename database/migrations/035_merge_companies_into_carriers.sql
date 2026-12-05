-- One list for companies and carriers (v1.43.0). The client: "company and carrier is same". The Carriers list becomes the one list:
-- it gets the City column the Companies list had, every company not already a carrier (same name, letter case ignored) is copied into it,
-- and an empty detail on a carrier is filled from the company with the same name. The companies table is LEFT AS IT IS (no longer read),
-- so nothing is lost. Links that pointed at a company row now point at the carrier row of the same name; roles that could manage the
-- companies can manage the one list.
ALTER TABLE carriers ADD COLUMN city VARCHAR(100) NULL;
UPDATE carriers SET address = (SELECT c.address FROM companies c WHERE LOWER(c.name) = LOWER(carriers.name)) WHERE (address IS NULL OR address = '') AND EXISTS (SELECT 1 FROM companies c2 WHERE LOWER(c2.name) = LOWER(carriers.name));
UPDATE carriers SET city = (SELECT c.city FROM companies c WHERE LOWER(c.name) = LOWER(carriers.name)) WHERE (city IS NULL OR city = '') AND EXISTS (SELECT 1 FROM companies c2 WHERE LOWER(c2.name) = LOWER(carriers.name));
UPDATE carriers SET phone = (SELECT c.phone FROM companies c WHERE LOWER(c.name) = LOWER(carriers.name)) WHERE (phone IS NULL OR phone = '') AND EXISTS (SELECT 1 FROM companies c2 WHERE LOWER(c2.name) = LOWER(carriers.name));
UPDATE carriers SET dot_number = (SELECT c.dot_number FROM companies c WHERE LOWER(c.name) = LOWER(carriers.name)) WHERE (dot_number IS NULL OR dot_number = '') AND EXISTS (SELECT 1 FROM companies c2 WHERE LOWER(c2.name) = LOWER(carriers.name));
UPDATE carriers SET mc_number = (SELECT c.mc_number FROM companies c WHERE LOWER(c.name) = LOWER(carriers.name)) WHERE (mc_number IS NULL OR mc_number = '') AND EXISTS (SELECT 1 FROM companies c2 WHERE LOWER(c2.name) = LOWER(carriers.name));
INSERT INTO carriers (name, address, city, phone, dot_number, mc_number, created_by, created_at, updated_at) SELECT c.name, c.address, c.city, c.phone, c.dot_number, c.mc_number, c.created_by, c.created_at, c.updated_at FROM companies c WHERE LOWER(c.name) NOT IN (SELECT LOWER(name) FROM carriers);
UPDATE jobs SET broker_id = (SELECT cr.id FROM carriers cr WHERE LOWER(cr.name) = LOWER(jobs.broker)) WHERE broker_id IS NOT NULL OR (broker IS NOT NULL AND broker <> '');
UPDATE jobs SET carrier_id = (SELECT cr.id FROM carriers cr WHERE LOWER(cr.name) = LOWER(jobs.carrier_name)) WHERE carrier_id IS NULL AND carrier_name IS NOT NULL AND carrier_name <> '';
INSERT INTO role_permissions (role_id, permission_id) SELECT rp.role_id, pc.id FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id JOIN permissions pc ON pc.name = 'carriers.manage' WHERE p.name = 'companies.manage' AND NOT EXISTS (SELECT 1 FROM role_permissions x WHERE x.role_id = rp.role_id AND x.permission_id = pc.id);
