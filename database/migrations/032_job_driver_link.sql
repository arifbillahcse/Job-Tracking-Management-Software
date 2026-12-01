-- Relationships, step 2 (v1.37.0): a real link from a job to its driver. jobs.driver_id points at the Drivers list (a foreman or helper is a
-- driver with that role). The driver NAME on the job stays exactly as it is; the id is added beside it and filled from the name (letter case
-- ignored). A job whose driver name is not in the list keeps driver_id empty and works as before. Nothing is removed or renamed.
ALTER TABLE jobs ADD COLUMN driver_id INT UNSIGNED NULL;
CREATE INDEX idx_jobs_driver_id ON jobs (driver_id);
UPDATE jobs SET driver_id = (SELECT d.id FROM drivers d WHERE LOWER(d.name) = LOWER(jobs.driver_name)) WHERE driver_name IS NOT NULL AND driver_name <> '';
