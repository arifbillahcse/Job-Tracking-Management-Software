-- Driver role (v1.33.0, client sheet "Driver can be Foreman or just driver", Driver: Foreman | Helper): every person is in the Drivers list with a
-- role, Driver (the default), Foreman or Helper. A driver with the role Foreman is also kept in the Foremen list (trips use it), by name.
-- Only adds a column and copies the existing foremen into Drivers: no foreman, trip or job is changed or removed.
ALTER TABLE drivers ADD COLUMN role VARCHAR(10) NOT NULL DEFAULT 'driver';
INSERT INTO drivers (name, phone, role, created_at, updated_at) SELECT f.name, f.phone, 'foreman', f.created_at, f.updated_at FROM foremen f WHERE LOWER(f.name) NOT IN (SELECT LOWER(d.name) FROM drivers d);
UPDATE drivers SET role = 'foreman' WHERE LOWER(name) IN (SELECT LOWER(f.name) FROM foremen f);
